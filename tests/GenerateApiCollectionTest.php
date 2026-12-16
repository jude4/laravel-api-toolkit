<?php

namespace JudeUfuoma\ApiToolkit\Tests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use JudeUfuoma\ApiToolkit\Providers\ApiToolkitServiceProvider;
use Orchestra\Testbench\TestCase;

class ApiToolkitExampleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => 'required|email',
            'age' => 'required|integer|min:18',
            'subscribe' => 'boolean',
            'password' => ['required', Password::min(12)->mixedCase()->numbers()->symbols()],
        ];
    }
}

class ApiToolkitExampleController
{
    /**
     * Create an example record.
     *
     * @bodyParam email email required Contact email. Example: ava@example.test
     * @bodyParam age integer required User age. Example: 29
     * @bodyParam display_name string optional Display name. Example: Ava Example
     * @bodyParam subscribe boolean Optional subscription flag.
     */
    public function store(ApiToolkitExampleRequest $request): array
    {
        return [];
    }

    /**
     * Create a record from documented parameters.
     *
     * @bodyParam name string required Record name. Example: Jane Doe
     * @bodyParam amount decimal required Amount. Example: 12.50
     */
    public function documentedStore(): array
    {
        return [];
    }

    /**
     * Return documented response examples.
     *
     * @response 200 {
     *     "data": {"id": 7, "name": "Ava Example"}
     * }
     * @response 404 {"message": "User not found"}
     */
    public function responseExamples(): array
    {
        return [];
    }

    /**
     * Retrieve a user.
     *
     * @urlParam user integer required The user ID. Example: 42
     */
    public function show(): array
    {
        return [];
    }

    /**
     * Find records.
     *
     * @queryParam q string Search term. Example: blue shoes
     * @queryParam page integer Page number. Example: 2
     */
    public function search(): array
    {
        return [];
    }
}

class GenerateApiCollectionTest extends TestCase
{
    /** @var array<int, string> */
    private array $generatedFiles = [];

    /** @var array<int, string> */
    private array $temporaryFiles = [];

    protected function getPackageProviders($app): array
    {
        return [ApiToolkitServiceProvider::class];
    }

    protected function tearDown(): void
    {
        foreach (array_merge($this->generatedFiles, $this->temporaryFiles) as $file) {
            File::delete($file);
        }

        parent::tearDown();
    }

    public function test_it_generates_a_postman_collection_with_form_request_examples(): void
    {
        Route::post('api/protected-records', [ApiToolkitExampleController::class, 'store'])
            ->middleware('auth:sanctum');

        $collection = $this->generateCollection();
        $item = $this->itemByName($collection, 'POST /api/protected-records');
        $request = $item['request'];

        $this->assertSame(
            'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            $collection['info']['schema'],
        );
        $this->assertSame('POST', $request['method']);
        $this->assertContains([
            'key' => 'Authorization',
            'value' => 'Bearer {{token}}',
            'type' => 'text',
        ], $request['header']);
        $this->assertContains([
            'key' => 'Content-Type',
            'value' => 'application/json',
            'type' => 'text',
        ], $request['header']);
        $this->assertSame([
            'email' => 'ava@example.test',
            'age' => 29,
            'subscribe' => true,
            'password' => 'Aa1!aaaaaaaa',
            'display_name' => 'Ava Example',
        ], json_decode($request['body']['raw'], true, 512, JSON_THROW_ON_ERROR));
        $this->assertSame('json', $request['body']['options']['raw']['language']);
    }

    public function test_it_uses_docblock_body_examples_for_controller_routes(): void
    {
        Route::post('api/documented-records', [ApiToolkitExampleController::class, 'documentedStore']);

        $collection = $this->generateCollection();
        $request = $this->itemByName($collection, 'POST /api/documented-records')['request'];

        $this->assertSame('Create a record from documented parameters.', $request['description']);
        $this->assertSame([
            'name' => 'Jane Doe',
            'amount' => 12.5,
        ], json_decode($request['body']['raw'], true, 512, JSON_THROW_ON_ERROR));
    }

    public function test_it_adds_documented_response_examples_to_postman_items(): void
    {
        Route::get('api/documented-response', [ApiToolkitExampleController::class, 'responseExamples']);
        Route::get(
            'api/text-response',
            /**
             * @response 400 Invalid input
             */
            function (): array {
                return [];
            },
        );

        $collection = $this->generateCollection();
        $responseExamples = $this->itemByName($collection, 'GET /api/documented-response')['response'];

        $this->assertCount(2, $responseExamples);
        $this->assertSame(200, $responseExamples[0]['code']);
        $this->assertSame('200 OK', $responseExamples[0]['status']);
        $this->assertSame('GET', $responseExamples[0]['originalRequest']['method']);
        $this->assertSame('application/json', $responseExamples[0]['header'][0]['value']);
        $this->assertSame([
            'data' => ['id' => 7, 'name' => 'Ava Example'],
        ], json_decode($responseExamples[0]['body'], true, 512, JSON_THROW_ON_ERROR));
        $this->assertSame(404, $responseExamples[1]['code']);
        $this->assertSame(['message' => 'User not found'], json_decode($responseExamples[1]['body'], true, 512, JSON_THROW_ON_ERROR));

        $textResponse = $this->itemByName($collection, 'GET /api/text-response')['response'][0];

        $this->assertSame(400, $textResponse['code']);
        $this->assertSame('Invalid input', $textResponse['body']);
        $this->assertSame('text', $textResponse['_postman_previewlanguage']);
    }

    public function test_it_reads_docblock_query_params_from_closure_routes(): void
    {
        Route::get(
            'api/users/{user}/search',
            /**
             * Search through a closure route.
             *
             * @urlParam user integer required User identifier. Example: 9
             * @queryParam q string Search term. Example: blue shoes
             * @queryParam page integer Page number. Example: 2
             */
            function (): array {
                return [];
            },
        );

        $collection = $this->generateCollection();
        $request = $this->itemByName($collection, 'GET /api/users/{user}/search')['request'];

        $this->assertSame([
            ['key' => 'q', 'value' => 'blue shoes', 'description' => 'Search term.'],
            ['key' => 'page', 'value' => '2', 'description' => 'Page number.'],
        ], $request['url']['query']);
        $this->assertSame([[
            'key' => 'user',
            'value' => '9',
            'description' => 'User identifier.',
        ]], $request['url']['variable']);
        $this->assertSame('Search through a closure route.', $request['description']);
    }

    public function test_it_honors_the_configured_prefix_and_route_files(): void
    {
        $routeFile = 'api-toolkit-' . Str::uuid() . '.php';
        $routePath = base_path("routes/{$routeFile}");
        File::ensureDirectoryExists(dirname($routePath));
        File::put($routePath, <<<'PHP'
<?php
\Illuminate\Support\Facades\Route::get('admin-api/records', function (): array {
    return [];
});
PHP);
        $this->temporaryFiles[] = $routePath;

        config([
            'api-toolkit.route_files' => [$routeFile],
            'api-toolkit.prefix' => 'admin-api',
        ]);

        Route::get('api/ignored', function (): array {
            return [];
        });

        $collection = $this->generateCollection();

        $this->assertSame(
            ['GET /admin-api/records'],
            array_column($this->requestItems($collection['item']), 'name'),
        );
    }

    public function test_it_formats_route_parameters_for_postman(): void
    {
        Route::get('api/users/{user}', function (): array {
            return [];
        });

        $collection = $this->generateCollection();
        $request = $this->itemByName($collection, 'GET /api/users/{user}')['request'];

        $this->assertSame('{{base_url}}/api/users/:user', $request['url']['raw']);
        $this->assertSame(['api', 'users', ':user'], $request['url']['path']);
        $this->assertSame([['key' => 'user', 'value' => '']], $request['url']['variable']);
    }

    public function test_it_uses_url_param_examples_and_descriptions(): void
    {
        Route::get('api/users/{user}', [ApiToolkitExampleController::class, 'show']);

        $collection = $this->generateCollection();
        $request = $this->itemByName($collection, 'GET /api/users/{user}')['request'];

        $this->assertSame('Retrieve a user.', $request['description']);
        $this->assertSame([[
            'key' => 'user',
            'value' => '42',
            'description' => 'The user ID.',
        ]], $request['url']['variable']);
    }

    public function test_it_groups_requests_by_controller(): void
    {
        Route::get('api/users', [ApiToolkitExampleController::class, 'search']);
        Route::get('api/users/{user}', [ApiToolkitExampleController::class, 'show']);

        $collection = $this->generateCollection();

        $this->assertSame(['ApiToolkitExample'], array_column($collection['item'], 'name'));
        $this->assertSame(
            ['GET /api/users', 'GET /api/users/{user}'],
            array_column($collection['item'][0]['item'], 'name'),
        );
    }

    public function test_it_groups_requests_by_uri_prefix(): void
    {
        config(['api-toolkit.group_by' => 'prefix']);

        Route::get('api/v1/users', function (): array {
            return [];
        });
        Route::get('api/v2/users', function (): array {
            return [];
        });

        $collection = $this->generateCollection();

        $this->assertSame(['v1', 'v2'], array_column($collection['item'], 'name'));
        $this->assertSame(
            ['GET /api/v1/users', 'GET /api/v2/users'],
            array_column($this->requestItems($collection['item']), 'name'),
        );
    }

    public function test_it_can_disable_collection_grouping(): void
    {
        config(['api-toolkit.group_by' => 'none']);

        Route::get('api/users', function (): array {
            return [];
        });
        Route::get('api/posts', function (): array {
            return [];
        });

        $collection = $this->generateCollection();

        $this->assertSame(
            ['GET /api/users', 'GET /api/posts'],
            array_column($collection['item'], 'name'),
        );
    }

    public function test_it_excludes_routes_by_name_uri_and_middleware_patterns(): void
    {
        config([
            'api-toolkit.group_by' => 'none',
            'api-toolkit.exclude' => [
                'names' => ['admin.*'],
                'uris' => ['api/private/*'],
                'middleware' => ['internal', 'auth:*'],
            ],
        ]);

        Route::get('api/admin/users', function (): array {
            return [];
        })->name('admin.users');

        Route::get('api/private/reports', function (): array {
            return [];
        })->name('reports.private');

        Route::get('api/internal/search', function (): array {
            return [];
        })->middleware('internal')->name('reports.internal');

        Route::get('api/account/profile', function (): array {
            return [];
        })->middleware('auth:sanctum')->name('account.profile');

        Route::get('api/public', function (): array {
            return [];
        })->name('public.index');

        $collection = $this->generateCollection();

        $this->assertSame(['GET /api/public'], array_column($collection['item'], 'name'));
    }

    private function generateCollection(): array
    {
        $relativePath = 'storage/framework/testing/api-toolkit-' . Str::uuid() . '.json';
        $path = base_path($relativePath);
        $this->generatedFiles[] = $path;

        $exitCode = Artisan::call('api-toolkit:generate', ['--output' => $relativePath]);

        $this->assertSame(0, $exitCode, Artisan::output());
        $this->assertFileExists($path);

        return json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
    }

    private function itemByName(array $collection, string $name): array
    {
        foreach ($this->requestItems($collection['item']) as $item) {
            if ($item['name'] === $name) {
                return $item;
            }
        }

        $this->fail("Collection item [{$name}] was not generated.");
    }

    private function requestItems(array $items): array
    {
        $requests = [];

        foreach ($items as $item) {
            if (isset($item['request'])) {
                $requests[] = $item;

                continue;
            }

            $requests = array_merge($requests, $this->requestItems($item['item'] ?? []));
        }

        return $requests;
    }
}
