<?php

namespace JudeUfuoma\ApiToolkit\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Routing\Route as RouteInstance;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use phpDocumentor\Reflection\DocBlockFactory;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use Stringable;
use Throwable;

class GenerateApiCollection extends Command
{
    protected $signature = 'api-toolkit:generate {--output= : Output file, relative to the application root unless absolute}';

    protected $description = 'Generate a Postman collection from Laravel API routes';

    public function handle(): int
    {
        try {
            $json = json_encode(
                $this->buildCollection(),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            );
        } catch (Throwable $exception) {
            $this->error('Could not generate the Postman collection: ' . $exception->getMessage());

            return self::FAILURE;
        }

        $outputPath = $this->resolveOutputPath((string) ($this->option('output') ?: 'postman_collection.json'));

        try {
            File::ensureDirectoryExists(dirname($outputPath));

            if (file_put_contents($outputPath, $json, LOCK_EX) !== strlen($json)) {
                $this->error("Could not write the Postman collection to [{$outputPath}].");

                return self::FAILURE;
            }
        } catch (Throwable $exception) {
            $this->error("Could not write the Postman collection to [{$outputPath}]: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $this->info("Postman collection generated at: {$outputPath}");

        return self::SUCCESS;
    }

    protected function buildCollection(): array
    {
        $this->loadConfiguredRouteFiles();

        $prefix = trim((string) config('api-toolkit.prefix', 'api'), '/');
        $groupBy = (string) config('api-toolkit.group_by', 'controller');

        if (! in_array($groupBy, ['controller', 'prefix', 'none'], true)) {
            throw new \InvalidArgumentException(
                "Invalid api-toolkit.group_by value [{$groupBy}]. Use [controller], [prefix], or [none].",
            );
        }

        $exclusionConfig = (array) config('api-toolkit.exclude', []);
        $exclusions = [
            'names' => (array) ($exclusionConfig['names'] ?? []),
            'uris' => (array) ($exclusionConfig['uris'] ?? []),
            'middleware' => (array) ($exclusionConfig['middleware'] ?? []),
        ];
        $routes = collect(Route::getRoutes())->filter(function (RouteInstance $route) use ($prefix): bool {
            if ($prefix === '') {
                return true;
            }

            $uri = trim($route->uri(), '/');

            return $uri === $prefix || str_starts_with($uri, $prefix . '/');
        })->reject(fn (RouteInstance $route): bool => $this->shouldExcludeRoute($route, $exclusions));

        $items = [];
        $folders = [];

        foreach ($routes as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $request = [
                    'method' => $method,
                    'header' => array_merge(
                        $this->getAuthHeader($route),
                        $this->getJsonHeader($method),
                    ),
                    'url' => $this->getUrl($route, $method),
                    'description' => $this->getRouteDocComment($route),
                ];

                $body = $this->getRequestBody($route, $method);

                if ($body !== null) {
                    $request['body'] = $body;
                }

                $item = [
                    'name' => $this->getRequestName($route, $method, $prefix),
                    'request' => $request,
                ];
                $responses = $this->getResponseExamples($route, $request);

                if ($responses !== []) {
                    $item['response'] = $responses;
                }

                $folderName = $this->getFolderName($route, $groupBy, $prefix);

                if ($folderName === null) {
                    $items[] = $item;

                    continue;
                }

                $folders[$folderName] ??= [
                    'name' => $folderName,
                    'item' => [],
                ];
                $folders[$folderName]['item'][] = $item;
            }
        }

        if ($groupBy !== 'none') {
            $items = array_values($folders);
        }

        return [
            'info' => [
                'name' => (config('app.name') ?: 'Laravel') . ' API',
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'item' => $items,
        ];
    }

    protected function shouldExcludeRoute(RouteInstance $route, array $exclusions): bool
    {
        if ($route->getName() !== null && $this->matchesAnyPattern($route->getName(), $exclusions['names'])) {
            return true;
        }

        if ($this->matchesAnyPattern($route->uri(), $exclusions['uris'])) {
            return true;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if ($this->matchesAnyPattern($middleware, $exclusions['middleware'])) {
                return true;
            }
        }

        return false;
    }

    protected function matchesAnyPattern(string $value, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (is_string($pattern) && Str::is($pattern, $value)) {
                return true;
            }
        }

        return false;
    }

    protected function getFolderName(RouteInstance $route, string $groupBy, string $prefix): ?string
    {
        if ($groupBy === 'none') {
            return null;
        }

        if ($groupBy === 'controller') {
            $controllerAction = $route->getAction('controller');

            if (is_string($controllerAction) && str_contains($controllerAction, '@')) {
                [$controller] = explode('@', $controllerAction, 2);
                $name = class_basename($controller);

                if (str_ends_with($name, 'Controller')) {
                    $name = substr($name, 0, -strlen('Controller'));
                }

                if ($name !== '') {
                    return $this->formatFolderName($name);
                }
            }
        }

        if ($groupBy === 'controller') {
            $segments = $this->getNamingSegments($route->uri(), $prefix);
            $segment = $segments[0] ?? '';

            return $segment !== '' ? $this->formatFolderName($segment) : 'Root';
        }

        $uri = trim($route->uri(), '/');

        if ($prefix !== '' && ($uri === $prefix || str_starts_with($uri, $prefix . '/'))) {
            $uri = trim(substr($uri, strlen($prefix)), '/');
        }

        $segment = explode('/', $uri, 2)[0] ?? '';

        return $segment !== '' ? $segment : 'Root';
    }

    protected function formatFolderName(string $name): string
    {
        $name = Str::headline($name);

        if (in_array(Str::lower($name), ['auth', 'authentication'], true)) {
            return 'Authentication';
        }

        return Str::plural(Str::singular($name));
    }

    protected function getRequestName(RouteInstance $route, string $method, string $prefix): string
    {
        $uri = trim($route->uri(), '/');
        $resource = $this->getResourceName($route, $uri, $prefix);
        $action = $this->getControllerAction($route) ?? $this->getNamedRouteAction($route);
        $name = $this->getRequestNameFromAction($action, $method, $resource, $uri, $prefix);

        if ($name === null) {
            $name = $this->getRequestNameFromUri($method, $resource, $uri, $prefix);
        }

        return $this->isAdminRoute($route, $uri, $prefix) ? 'Admin ' . $name : $name;
    }

    protected function getControllerAction(RouteInstance $route): ?string
    {
        $controllerAction = $route->getAction('controller');

        if (! is_string($controllerAction) || ! str_contains($controllerAction, '@')) {
            return null;
        }

        [, $action] = explode('@', $controllerAction, 2);

        return $action !== '' ? $action : null;
    }

    protected function getNamedRouteAction(RouteInstance $route): ?string
    {
        $name = $route->getName();

        if (! is_string($name) || ! str_contains($name, '.')) {
            return null;
        }

        $segments = explode('.', $name);
        $action = end($segments);

        return is_string($action) ? $action : null;
    }

    protected function getRequestNameFromAction(
        ?string $action,
        string $method,
        ?string $resource,
        string $uri,
        string $prefix,
    ): ?string {
        if ($action === null || in_array(Str::lower($action), ['__invoke', 'closure'], true)) {
            return null;
        }

        $normalizedAction = Str::lower(preg_replace('/[^A-Za-z0-9]/', '', $action) ?? $action);
        $resourceName = $resource !== null ? Str::headline(Str::singular($resource)) : null;
        $pluralResource = $resourceName !== null ? Str::plural($resourceName) : null;

        if (in_array($normalizedAction, ['login', 'register', 'logout', 'refreshtoken', 'refresh', 'forgotpassword', 'resetpassword'], true)) {
            return match ($normalizedAction) {
                'login' => 'Login',
                'register' => 'Register',
                'logout' => 'Logout',
                'refreshtoken', 'refresh' => 'Refresh Token',
                'forgotpassword' => 'Forgot Password',
                'resetpassword' => 'Reset Password',
            };
        }

        if (in_array($normalizedAction, ['me', 'currentuser', 'getcurrentuser'], true)) {
            return 'Get Current User';
        }

        if (in_array($normalizedAction, ['index', 'list'], true) && $pluralResource !== null) {
            return 'List ' . $pluralResource;
        }

        if ((in_array($normalizedAction, ['store', 'create'], true) || Str::endsWith($normalizedAction, 'store'))
            && $resourceName !== null) {
            return 'Create ' . $resourceName;
        }

        if (in_array($normalizedAction, ['show', 'get'], true) && $resourceName !== null) {
            if ($this->isCurrentUserRoute($uri, $method, $prefix)) {
                return 'Get Current User';
            }

            return 'Get ' . $resourceName . ' by ID';
        }

        if ((in_array($normalizedAction, ['update', 'edit'], true) || Str::startsWith($normalizedAction, 'update'))
            && $resourceName !== null) {
            $suffix = $normalizedAction === 'update'
                ? $this->getPathSuffixAfterParameter($uri, $prefix)
                : Str::headline(substr($action, strlen('update')));

            return 'Update ' . $resourceName . ($suffix !== '' ? ' ' . $suffix : '');
        }

        if (in_array($normalizedAction, ['destroy', 'delete', 'remove'], true) && $resourceName !== null) {
            return 'Delete ' . $resourceName;
        }

        if (in_array($normalizedAction, ['search', 'find'], true) && $pluralResource !== null) {
            return 'Search ' . $pluralResource;
        }

        $actionLabel = Str::headline($action);

        foreach (['get', 'list', 'create', 'update', 'delete', 'remove', 'search', 'upload', 'download', 'export', 'import', 'approve', 'reject', 'cancel', 'verify', 'send', 'generate'] as $verb) {
            if (Str::startsWith($normalizedAction, $verb) && $actionLabel !== '') {
                if ($verb === 'update' && $resourceName !== null) {
                    $suffix = Str::headline(substr($action, strlen('update')));

                    return 'Update ' . $resourceName . ($suffix !== '' ? ' ' . $suffix : '');
                }

                return $actionLabel;
            }
        }

        if ($method === 'GET' && $resourceName === 'Report') {
            return 'Get ' . $actionLabel . ' Report';
        }

        return null;
    }

    protected function getRequestNameFromUri(
        string $method,
        ?string $resource,
        string $uri,
        string $prefix,
    ): string {
        if ($this->isCurrentUserRoute($uri, $method, $prefix)) {
            return 'Get Current User';
        }

        $resourceName = $resource !== null ? Str::headline(Str::singular($resource)) : null;
        $pluralResource = $resourceName !== null ? Str::plural($resourceName) : null;
        $segments = $this->getNamingSegments($uri, $prefix);
        $lastSegment = $segments === [] ? '' : (string) end($segments);
        $actionName = $this->getActionLabelFromPath($lastSegment);
        $hasParameter = preg_match('/\{[^}]+\}/', $uri) === 1;

        if ($actionName !== null && ($resourceName === null || $lastSegment !== $resource)) {
            if (in_array($actionName, ['Login', 'Register', 'Logout', 'Refresh Token', 'Forgot Password', 'Reset Password'], true)) {
                return $actionName;
            }

            if (in_array($method, ['PUT', 'PATCH'], true) && $resourceName !== null) {
                return 'Update ' . $resourceName . ' ' . $actionName;
            }

            if ($method === 'GET' && $resourceName === 'Report') {
                return 'Get ' . $actionName . ' Report';
            }

            if ($method === 'GET' && $pluralResource !== null) {
                return 'Search ' . $pluralResource;
            }

            if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                return $actionName . ($resourceName !== null ? ' ' . $resourceName : '');
            }
        }

        if ($resourceName === null) {
            $label = $lastSegment !== '' ? Str::headline($lastSegment) : 'API';

            return $method === 'GET' ? 'Get ' . $label : Str::headline($method) . ' ' . $label;
        }

        if (in_array($method, ['PUT', 'PATCH'], true) && $hasParameter) {
            $suffix = $this->getPathSuffixAfterParameter($uri, $prefix);

            if ($suffix !== '') {
                return 'Update ' . $resourceName . ' ' . $suffix;
            }
        }

        return match ($method) {
            'GET' => $hasParameter
                ? 'Get ' . $resourceName . ' by ID'
                : ($this->isCollectionRoute($segments, $resourceName) ? 'List ' . $pluralResource : 'Get ' . $resourceName),
            'POST' => 'Create ' . $resourceName,
            'PUT', 'PATCH' => 'Update ' . $resourceName,
            'DELETE' => 'Delete ' . $resourceName,
            default => Str::headline($method) . ' ' . $resourceName,
        };
    }

    protected function getResourceName(RouteInstance $route, string $uri, string $prefix): ?string
    {
        $segments = $this->getNamingSegments($uri, $prefix);
        $firstSegment = $segments[0] ?? null;

        if ($firstSegment !== null && preg_match('/^\{[^}]+\}$/', $firstSegment) !== 1
            && ! in_array(Str::lower($firstSegment), ['auth', 'authentication', 'login', 'register', 'logout', 'refresh', 'forgot-password', 'reset-password'], true)) {
            return Str::singular(Str::headline($firstSegment));
        }

        $controllerAction = $route->getAction('controller');

        if (is_string($controllerAction)) {
            $controller = str_contains($controllerAction, '@')
                ? explode('@', $controllerAction, 2)[0]
                : $controllerAction;
            $name = class_basename($controller);

            if (str_ends_with($name, 'Controller')) {
                $name = substr($name, 0, -strlen('Controller'));
            }

            if ($name !== '' && ! in_array(Str::lower($name), ['auth', 'authentication'], true)) {
                return Str::singular(Str::headline($name));
            }
        }

        return null;
    }

    protected function getNamingSegments(string $uri, string $prefix): array
    {
        $segments = array_values(array_filter(explode('/', trim($uri, '/')), static fn (string $segment): bool => $segment !== ''));
        $prefixSegments = array_values(array_filter(explode('/', trim($prefix, '/')), static fn (string $segment): bool => $segment !== ''));

        if ($prefixSegments !== [] && array_slice($segments, 0, count($prefixSegments)) === $prefixSegments) {
            $segments = array_slice($segments, count($prefixSegments));
        }

        $segments = array_values(array_filter($segments, static fn (string $segment): bool => preg_match('/^v\d+$/i', $segment) !== 1
            && Str::lower($segment) !== 'admin'));
        $hasAdditionalSegments = count($segments) > 1;

        return array_values(array_filter($segments, static function (string $segment) use ($hasAdditionalSegments): bool {
            return ! ($hasAdditionalSegments && Str::lower($segment) === 'user');
        }));
    }

    protected function isCollectionRoute(array $segments, string $resourceName): bool
    {
        $resourceSegment = null;

        foreach ($segments as $segment) {
            if (preg_match('/^\{[^}]+\}$/', (string) $segment) !== 1) {
                $resourceSegment = (string) $segment;

                break;
            }
        }

        return $resourceSegment !== null
            && Str::lower(Str::headline($resourceSegment)) === Str::lower(Str::plural($resourceName));
    }

    protected function getActionLabelFromPath(string $segment): ?string
    {
        $normalized = Str::lower(str_replace(['-', '_'], '', $segment));

        return match ($normalized) {
            'login' => 'Login',
            'register', 'signup' => 'Register',
            'logout' => 'Logout',
            'refresh', 'refreshtoken' => 'Refresh Token',
            'forgotpassword' => 'Forgot Password',
            'resetpassword' => 'Reset Password',
            'search' => 'Search',
            default => null,
        };
    }

    protected function getPathSuffixAfterParameter(string $uri, string $prefix): string
    {
        $segments = $this->getNamingSegments($uri, $prefix);
        $parameterIndex = null;

        foreach ($segments as $index => $segment) {
            if (preg_match('/^\{[^}]+\}$/', $segment) === 1) {
                $parameterIndex = $index;
            }
        }

        if ($parameterIndex === null) {
            return '';
        }

        $suffix = array_slice($segments, $parameterIndex + 1);

        return $suffix === [] ? '' : Str::headline(implode(' ', $suffix));
    }

    protected function isCurrentUserRoute(string $uri, string $method, string $prefix): bool
    {
        if ($method !== 'GET') {
            return false;
        }

        $segments = $this->getNamingSegments($uri, $prefix);

        return count($segments) === 1 && in_array(Str::lower($segments[0]), ['user', 'me', 'current-user'], true);
    }

    protected function isAdminRoute(RouteInstance $route, string $uri, string $prefix): bool
    {
        $controller = $route->getAction('controller');

        if (is_string($controller) && str_contains(strtolower($controller), '\\admin\\')) {
            return true;
        }

        $segments = array_values(array_filter(explode('/', trim($uri, '/')), static fn (string $segment): bool => $segment !== ''));
        $prefixSegments = array_values(array_filter(explode('/', trim($prefix, '/')), static fn (string $segment): bool => $segment !== ''));

        if ($prefixSegments !== [] && array_slice($segments, 0, count($prefixSegments)) === $prefixSegments) {
            $segments = array_slice($segments, count($prefixSegments));
        }

        return in_array('admin', array_map(static fn (string $segment): string => Str::lower($segment), $segments), true);
    }

    protected function loadConfiguredRouteFiles(): void
    {
        foreach ((array) config('api-toolkit.route_files', []) as $file) {
            $path = base_path("routes/{$file}");

            if (is_file($path)) {
                require_once $path;
            }
        }
    }

    protected function getUrl(RouteInstance $route, string $method): array
    {
        $uri = trim($route->uri(), '/');
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)(?:\?)?\}/', $uri, $matches);

        $postmanPath = preg_replace_callback(
            '/\{([A-Za-z_][A-Za-z0-9_]*)(?:\?)?\}/',
            static fn (array $match): string => ':' . $match[1],
            $uri,
        ) ?? $uri;
        $documentedParams = $this->getDocumentedParams($this->getRawDocComment($route), 'urlParam');
        $variables = array_map(static function (string $key) use ($documentedParams): array {
            $variable = [
                'key' => $key,
                'value' => (string) ($documentedParams[$key]['example'] ?? ''),
            ];
            $description = $documentedParams[$key]['description'] ?? '';

            if ($description !== '') {
                $variable['description'] = $description;
            }

            return $variable;
        }, $matches[1]);

        return [
            'raw' => '{{base_url}}/' . $postmanPath,
            'host' => ['{{base_url}}'],
            'path' => $postmanPath === '' ? [] : explode('/', $postmanPath),
            'query' => $this->getQueryParams($route, $method),
            'variable' => $variables,
        ];
    }

    protected function resolveOutputPath(string $path): string
    {
        $isWindowsAbsolute = strlen($path) >= 3
            && ctype_alpha($path[0])
            && $path[1] === ':'
            && in_array($path[2], ['\\', '/'], true);
        $isAbsolute = str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || $isWindowsAbsolute;

        return $isAbsolute ? $path : base_path($path);
    }

    protected function getAuthHeader(RouteInstance $route): array
    {
        $isAuthenticated = collect($route->gatherMiddleware())->contains(
            static fn (string $middleware): bool => $middleware === 'auth'
                || str_starts_with($middleware, 'auth:'),
        );

        return $isAuthenticated ? [[
            'key' => 'Authorization',
            'value' => 'Bearer {{token}}',
            'type' => 'text',
        ]] : [];
    }

    protected function getJsonHeader(string $method): array
    {
        return in_array($method, ['POST', 'PUT', 'PATCH'], true) ? [[
            'key' => 'Content-Type',
            'value' => 'application/json',
            'type' => 'text',
        ]] : [];
    }

    protected function getRouteDocComment(RouteInstance $route): string
    {
        $docComment = $this->getRawDocComment($route);

        if ($docComment === '') {
            return '';
        }

        try {
            return DocBlockFactory::createInstance()->create($docComment)->getSummary();
        } catch (Throwable) {
            return '';
        }
    }

    protected function getQueryParams(RouteInstance $route, string $method): array
    {
        if (! in_array($method, ['GET', 'DELETE'], true)) {
            return [];
        }

        $params = [];

        foreach ($this->getDocumentedParams($this->getRawDocComment($route), 'queryParam') as $key => $param) {
            $params[] = [
                'key' => $key,
                'value' => (string) $param['example'],
                'description' => $param['description'],
            ];
        }

        return $params;
    }

    protected function getRequestBody(RouteInstance $route, string $method): ?array
    {
        if (! in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            return null;
        }

        $rules = $this->getFormRequestRules($route);

        if ($rules !== null && $rules !== []) {
            $params = [];

            foreach ($rules as $field => $rule) {
                $params[$field] = $this->generateExampleFromRule($rule);
            }

            foreach ($this->getDocumentedParams($this->getRawDocComment($route), 'bodyParam') as $key => $param) {
                if ($param['has_example']) {
                    $params[$key] = $this->castExample($param['example'], $param['type']);
                }
            }
        } else {
            $params = [];

            foreach ($this->getDocumentedParams($this->getRawDocComment($route), 'bodyParam') as $key => $param) {
                $params[$key] = $this->castExample($param['example'], $param['type']);
            }

            if ($params === []) {
                $params = ['sample_key' => 'sample_value'];
            }
        }

        return [
            'mode' => 'raw',
            'raw' => json_encode(
                $params,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ),
            'options' => [
                'raw' => ['language' => 'json'],
            ],
        ];
    }

    protected function getResponseExamples(RouteInstance $route, array $originalRequest): array
    {
        $examples = $this->getDocumentedResponses($this->getRawDocComment($route));
        $responses = [];

        foreach ($examples as $example) {
            $code = $example['code'];
            $statusText = \Symfony\Component\HttpFoundation\Response::$statusTexts[$code] ?? 'Unknown';
            $body = $example['body'];
            $isJson = false;

            if ($body !== '') {
                try {
                    $decodedBody = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
                    $body = json_encode(
                        $decodedBody,
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
                    );
                    $isJson = true;
                } catch (\JsonException) {
                    // Keep non-JSON examples as plain text.
                }
            }

            $responses[] = [
                'name' => "{$code} {$statusText}",
                'originalRequest' => $originalRequest,
                'status' => "{$code} {$statusText}",
                'code' => $code,
                'header' => $isJson ? [[
                    'key' => 'Content-Type',
                    'value' => 'application/json',
                    'type' => 'text',
                ]] : [],
                'body' => $body,
                '_postman_previewlanguage' => $isJson ? 'json' : 'text',
            ];
        }

        return $responses;
    }

    protected function getDocumentedResponses(string $docComment): array
    {
        $responses = [];
        $currentResponse = null;

        foreach (preg_split('/\R/', $docComment) ?: [] as $line) {
            $line = trim(preg_replace('/^\s*\*\s?/', '', $line) ?? $line);

            if ($line === '' || $line === '/') {
                continue;
            }

            if (preg_match('/^@response\s+(\d{3})(?:\s+(.*))?$/i', $line, $matches)) {
                if ($currentResponse !== null) {
                    $responses[] = $currentResponse;
                }

                $code = (int) $matches[1];

                if ($code < 100 || $code > 599) {
                    throw new \InvalidArgumentException("Invalid @response status code [{$code}].");
                }

                $currentResponse = [
                    'code' => $code,
                    'body' => trim($matches[2] ?? ''),
                ];

                continue;
            }

            if ($currentResponse === null) {
                continue;
            }

            if (str_starts_with($line, '@')) {
                $responses[] = $currentResponse;
                $currentResponse = null;

                continue;
            }

            if ($line !== '') {
                $currentResponse['body'] .= $currentResponse['body'] === '' ? $line : "\n{$line}";
            }
        }

        if ($currentResponse !== null) {
            $responses[] = $currentResponse;
        }

        return $responses;
    }

    protected function getDocumentedParams(string $docComment, string $tag): array
    {
        $params = [];
        $pattern = '/^@' . preg_quote($tag, '/') . '\s+([^\s]+)\s+([^\s]+)(?:\s+(.*))?/i';

        foreach (preg_split('/\R/', $docComment) ?: [] as $line) {
            $line = trim(preg_replace('/^\s*\*\s?/', '', $line) ?? $line);

            if (! preg_match($pattern, $line, $matches)) {
                continue;
            }

            $details = trim($matches[3] ?? '');
            $example = null;

            if (preg_match('/\bExample:\s*(.+?)\s*$/i', $details, $exampleMatch)) {
                $example = trim($exampleMatch[1], " \t\n\r\0\x0B\"'");
                $details = trim(substr($details, 0, strpos($details, $exampleMatch[0])));
            }

            $details = preg_replace('/^(?:required|optional)\s+/i', '', $details) ?? $details;

            $params[$matches[1]] = [
                'type' => strtolower($matches[2]),
                'description' => $details,
                'example' => $example ?? match ($tag) {
                    'queryParam' => 'sample',
                    'urlParam' => '',
                    default => 'sample_value',
                },
                'has_example' => $example !== null,
            ];
        }

        return $params;
    }

    protected function getRawDocComment(RouteInstance $route): string
    {
        $reflection = $this->getRouteReflection($route);

        if ($reflection === null) {
            return '';
        }

        return $reflection->getDocComment() ?: '';
    }

    protected function getRouteReflection(RouteInstance $route): ?ReflectionFunctionAbstract
    {
        $uses = $route->getAction('uses');

        if ($uses instanceof \Closure) {
            return new ReflectionFunction($uses);
        }

        $controllerAction = $route->getAction('controller');

        if (! is_string($controllerAction) || ! str_contains($controllerAction, '@')) {
            return null;
        }

        [$controller, $method] = explode('@', $controllerAction, 2);

        if (! class_exists($controller) || ! method_exists($controller, $method)) {
            return null;
        }

        try {
            return new ReflectionMethod($controller, $method);
        } catch (Throwable) {
            return null;
        }
    }

    protected function getFormRequestRules(RouteInstance $route): ?array
    {
        $reflection = $this->getRouteReflection($route);

        if ($reflection === null) {
            return null;
        }

        foreach ($reflection->getParameters() as $parameter) {
            $type = $parameter->getType();

            if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $requestClass = $type->getName();

            if (! is_a($requestClass, \Illuminate\Foundation\Http\FormRequest::class, true)) {
                continue;
            }

            try {
                $request = app()->build($requestClass);
                $rules = $request->rules();

                return is_array($rules) ? $rules : null;
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    protected function generateExampleFromRule(mixed $rules): mixed
    {
        if ($rules instanceof Password) {
            return $this->generateExampleFromPasswordRule($rules);
        }

        $rules = is_array($rules) ? $rules : (is_string($rules) ? explode('|', $rules) : []);
        $names = [];

        foreach ($rules as $rule) {
            if ($rule instanceof Password) {
                return $this->generateExampleFromPasswordRule($rule);
            }

            if (! is_string($rule) && ! ($rule instanceof Stringable)) {
                continue;
            }

            $names[] = strtolower(trim(explode(':', (string) $rule, 2)[0]));
        }

        if (in_array('decimal', $names, true)) {
            return 123.45;
        }

        if (array_intersect($names, ['integer', 'int', 'numeric'])) {
            return 123;
        }

        if (in_array('boolean', $names, true) || in_array('bool', $names, true)) {
            return true;
        }

        if (array_intersect($names, ['date', 'date_format'])) {
            return now()->toDateString();
        }

        if (in_array('email', $names, true)) {
            return 'example@test.com';
        }

        if (in_array('url', $names, true)) {
            return 'https://example.test';
        }

        if (in_array('array', $names, true) || in_array('list', $names, true)) {
            return [];
        }

        if (in_array('json', $names, true)) {
            return '{}';
        }

        return 'example_value';
    }

    protected function generateExampleFromPasswordRule(Password $rule): string
    {
        if (! method_exists($rule, 'appliedRules')) {
            return 'Aa1!aaaaaaaa';
        }

        $settings = $rule->appliedRules();

        if (! is_array($settings)) {
            return 'Aa1!aaaaaaaa';
        }

        $example = '';

        if ($settings['mixedCase'] ?? false) {
            $example = 'Aa';
        } elseif ($settings['letters'] ?? false) {
            $example = 'a';
        }

        if ($settings['numbers'] ?? false) {
            $example .= '1';
        }

        if ($settings['symbols'] ?? false) {
            $example .= '!';
        }

        if ($example === '') {
            $example = 'ExamplePass1!';
        }

        $minimumLength = max(1, (int) ($settings['min'] ?? 8));
        $maximumLength = isset($settings['max']) ? max(1, (int) $settings['max']) : null;
        $targetLength = max(strlen($example), $minimumLength);

        if ($maximumLength !== null) {
            $targetLength = min($targetLength, $maximumLength);
        }

        if (strlen($example) > $targetLength) {
            $example = substr($example, 0, $targetLength);
        }

        return str_pad($example, $targetLength, 'a');
    }

    protected function castExample(string $example, string $type): mixed
    {
        if (in_array($type, ['integer', 'int'], true) && is_numeric($example)) {
            return (int) $example;
        }

        if (in_array($type, ['numeric', 'number', 'float', 'double', 'decimal'], true) && is_numeric($example)) {
            return str_contains($example, '.') ? (float) $example : (int) $example;
        }

        if (in_array($type, ['boolean', 'bool'], true)) {
            $boolean = filter_var($example, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            return $boolean ?? $example;
        }

        if (in_array($type, ['array', 'object', 'json'], true)) {
            $decoded = json_decode($example, true);

            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $example;
    }
}
