<h1 align="center">ApiToolkit</h1>

<p align="center">
  <a href="https://packagist.org/packages/judeufuoma/api-toolkit"><img src="https://img.shields.io/packagist/v/judeufuoma/api-toolkit?label=stable" alt="Latest Stable Version"></a>
  <a href="https://packagist.org/packages/judeufuoma/api-toolkit"><img src="https://img.shields.io/packagist/dt/judeufuoma/api-toolkit" alt="Downloads"></a>
  <a href="https://github.com/jude4/laravel-api-toolkit/actions/workflows/laravel.yml"><img src="https://github.com/jude4/laravel-api-toolkit/actions/workflows/laravel.yml/badge.svg?branch=main" alt="Package tests"></a>
  <a href="https://packagist.org/packages/judeufuoma/api-toolkit"><img src="https://img.shields.io/packagist/php-v/judeufuoma/api-toolkit" alt="PHP Version"></a>
  <a href="LICENSE"><img src="https://img.shields.io/packagist/l/judeufuoma/api-toolkit" alt="License"></a>
</p>

ApiToolkit is a Laravel package that generates a Postman Collection v2.1 JSON file from your application's registered API routes. The generated collection can include readable request names, route parameters, documented query and body examples, FormRequest-based sample bodies, authentication headers, and response examples.

ApiToolkit generates collection files; it does not send requests to your API.

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Quick start](#quick-start)
- [Generated names and folders](#generated-names-and-folders)
- [Configuration](#configuration)
- [Postman environment variables](#postman-environment-variables)
- [Documenting parameters](#documenting-parameters)
- [FormRequest sample bodies](#formrequest-sample-bodies)
- [Documenting responses](#documenting-responses)
- [Command reference](#command-reference)
- [Troubleshooting](#troubleshooting)
- [Compatibility and tests](#compatibility-and-tests)
- [Contributing and support](#contributing-and-support)
- [License](#license)

## Requirements

- PHP `^8.0`, subject to the PHP version required by the Laravel version in your application. Laravel 13 requires PHP 8.3 or later.
- Laravel 9 through 13.

ApiToolkit is registered through Laravel package auto-discovery; you do not need to add its service provider manually.

## Installation

Install the package in your Laravel application with Composer:

```bash
composer require judeufuoma/api-toolkit
```

## Quick start

From your Laravel application root, generate a collection:

```bash
php artisan api-toolkit:generate
```

By default, the command writes `postman_collection.json` to your application root and includes registered routes whose URI starts with `api`.

Import the generated JSON file into Postman. If you change routes or documentation later, run the command again and import the newly generated file to refresh the collection.

## Generated names and folders

By default, requests are grouped by controller. Controller folders are made readable and plural, for example `Users`, `Orders`, and `Authentication`. The request's HTTP method remains visible in Postman; the request name describes the operation:

| Laravel action or route | Generated request name |
| --- | --- |
| `index` | `List Users` |
| `show` | `Get User by ID` |
| `store` | `Create User` |
| `update` | `Update User` |
| `destroy` | `Delete User` |
| `PATCH /orders/{order}/status` | `Update Order Status` |
| `login`, `register`, `logout` | `Login`, `Register`, `Logout` |

The generator uses controller actions, route names, and URI segments to produce operation names. Closure routes use their URI as a fallback. Admin routes receive an `Admin` prefix to distinguish them from matching user operations. Use descriptive controller action names for custom operations.

The `group_by` option controls the folder layout:

- `controller` (default): group by controller, with the URI as a fallback for closure routes.
- `prefix`: group by the first URI segment after the configured prefix, such as `v1` or `v2`.
- `none`: put all requests directly in the collection.

## Configuration

Publish the package configuration into your application:

```bash
php artisan vendor:publish --tag=api-toolkit-config
```

This creates `config/api-toolkit.php`. Its defaults are:

```php
return [
    'route_files' => [],
    'prefix' => 'api',
    'group_by' => 'controller',
    'exclude' => [
        'names' => [],
        'uris' => [],
        'middleware' => [],
    ],
];
```

### Route files

Laravel loads its standard route files during application boot. Add a filename to `route_files` only when your application does not already load that file. Files are resolved under the application's `routes/` directory.

```php
'route_files' => ['admin-api.php'],
```

### Route prefix

Only routes whose URI starts with `prefix` are included. The default is `api`. Set it to an empty string to include all registered routes:

```php
'prefix' => '',
```

### Collection grouping

Set `group_by` to `controller`, `prefix`, or `none` as described above. Any other value causes the command to fail with a configuration error.

### Excluding routes

Routes can be excluded by Laravel route name, URI, or middleware. Patterns support `*` wildcards; a route is excluded when any configured pattern matches:

```php
'exclude' => [
    'names' => ['admin.*'],
    'uris' => ['api/internal/*'],
    'middleware' => ['auth:*'],
],
```

## Postman environment variables

Generated request URLs use `{{base_url}}`; authenticated requests also use `{{token}}`. Create these variables in a Postman environment before sending requests:

- `base_url`: the API host, for example `https://api.example.test`. Do not include a trailing slash or the `/api` path because the generated URL adds the route URI.
- `token`: the access token value only. The generated `Authorization` header adds the `Bearer` prefix.

The `Authorization` header is added when a route uses Laravel's `auth` middleware, including guard forms such as `auth:sanctum`.

## Documenting parameters

Add `@urlParam`, `@queryParam`, or `@bodyParam` tags to a controller action or route closure docblock. Each tag uses a name, type, optional `required`/`optional` marker, description, and optional `Example:` value.

```php
/**
 * Return one user.
 *
 * @urlParam user integer required The user's ID. Example: 42
 * @queryParam include string optional Related data to include. Example: profile
 */
public function show()
{
    // ...
}
```

For request bodies:

```php
/**
 * Create a user.
 *
 * @bodyParam name string required The user's name. Example: Ava Example
 * @bodyParam age integer required The user's age. Example: 29
 */
public function store(StoreUserRequest $request)
{
    // ...
}
```

Parameter behavior:

- `@urlParam` values and descriptions are matched to `{parameters}` in the route URI and become Postman path variables.
- `@queryParam` tags become query parameters for `GET` and `DELETE` requests.
- `@bodyParam` tags become JSON fields for `POST`, `PUT`, and `PATCH` requests.
- Numeric and boolean examples are converted to JSON numbers and booleans when their declared types allow it. Valid JSON examples declared as `array`, `object`, or `json` are decoded into JSON values.
- The first docblock summary is used as the request description.

## FormRequest sample bodies

For `POST`, `PUT`, and `PATCH` routes whose controller action accepts a Laravel `FormRequest`, ApiToolkit builds a sample JSON body from its validation rules. It recognizes common rules such as integer, numeric, decimal, boolean, date, email, URL, array, JSON, and Laravel's `Password` rule object. Unrecognized string rules use a generic sample value.

An explicit `Example:` on a `@bodyParam` overrides the generated value for that field. Explicit body examples for fields not present in the FormRequest rules are also included. Treat generated values as examples and adjust them to your API's requirements.

When a write route has no FormRequest rules or documented body parameters, the generated body contains a generic `sample_key` field.

## Documenting responses

Add one `@response` tag per example in a controller action or route closure docblock. Use an HTTP status code followed by a JSON or plain text body. JSON bodies can span multiple lines:

```php
/**
 * Return one user.
 *
 * @response 200 {
 *     "data": {"id": 42, "name": "Ava Example"}
 * }
 * @response 404 {"message": "User not found"}
 */
public function show()
{
    // ...
}
```

Status codes must be between `100` and `599`. Valid JSON examples are formatted as JSON in Postman; other bodies are kept as text.

## Command reference

```bash
php artisan api-toolkit:generate
```

Choose a different output file with `--output`. Relative paths are resolved from the Laravel application root; absolute paths are also accepted:

```bash
php artisan api-toolkit:generate --output=storage/postman/api.json
```

The command returns a non-zero exit code and prints an error if collection generation or file writing fails.

## Troubleshooting

- **The collection is empty:** confirm that the routes are registered and their URIs begin with the configured `prefix`. Set `prefix` to `''` to include all registered routes.
- **Routes from a custom file are missing:** confirm Laravel loads the file, or add its filename under `route_files` if it is not already loaded.
- **A protected request has no bearer header:** confirm the route uses Laravel's `auth` middleware.
- **Postman still shows old names or request details:** regenerate the JSON and re-import the updated file into Postman.
- **A sample body does not match your API:** add explicit `@bodyParam` examples or provide validation rules through a `FormRequest`.

## Compatibility and tests

ApiToolkit supports Laravel 9 through 13. The CI workflow tests these combinations:

| Laravel | CI PHP | Orchestra Testbench |
| --- | --- | --- |
| 9 | 8.0 | `^7.50` |
| 10 | 8.1 | `^8.31` |
| 11 | 8.2 | `^9.9` |
| 12 | 8.5 | `^10.2` |
| 13 | 8.6 | `^11.0` |

To run the package tests from a repository checkout, install development dependencies and run PHPUnit:

```bash
composer install
vendor/bin/phpunit --no-coverage
```

On Windows PowerShell, use:

```powershell
.\vendor\bin\phpunit --no-coverage
```

## Contributing and support

Bug reports and feature requests can be opened in the [GitHub issue tracker](https://github.com/jude4/laravel-api-toolkit/issues). Contributions are welcome; open a pull request against the `main` branch. See the [changelog](CHANGELOG.md) for project changes.

## License

ApiToolkit is open-source software licensed under the [MIT License](LICENSE).
