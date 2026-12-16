# ApiToolkit — Laravel Postman Collection Generator

![Downloads](https://img.shields.io/packagist/dt/judeufuoma/api-toolkit?color=blue)

ApiToolkit generates an importable Postman collection from your Laravel routes. It can include route descriptions, documented query and body parameters, FormRequest-based sample bodies, and authentication headers.

## Requirements

- PHP `^8.0` (PHP 8.x), subject to the PHP version required by the Laravel version in your application. Laravel 13 requires PHP 8.3 or later.
- Laravel 9 through 13.

## Features

- Automatically generates a Postman collection from Laravel API routes.
- Includes registered HTTP methods, except `HEAD`.
- Names requests after their API operation, such as `List Users`, `Get User by ID`, or `Update Order Status`.
- Reads `@urlParam`, `@queryParam`, and `@bodyParam` annotations from controller methods and route closures.
- Includes documented `@response` examples with their HTTP status and body.
- Groups generated requests into pluralized Postman folders by controller, such as `Users`, `Orders`, and `Authentication`, or by URI prefix.
- Can exclude routes by name, URI pattern, or middleware.
- Uses FormRequest validation rules, including Password rule objects, to generate sample request bodies.
- Adds bearer authorization headers for routes using `auth` middleware.
- Outputs a JSON file that can be directly imported into Postman.

## Installation

To install **ApiToolkit**, follow these steps:

### 1. Install via Composer

In your Laravel project, run:

```bash
composer require judeufuoma/api-toolkit
```
### 2. Generate the Postman collection

Once installed, you can generate the Postman collection by running the following command:

```bash
php artisan api-toolkit:generate
```
By default, the command writes `postman_collection.json` to your Laravel application root. It includes routes whose URI starts with the configured prefix, `api` by default.

Pass `--output` to choose another file. Relative paths are resolved from the Laravel application root:

```bash
php artisan api-toolkit:generate --output=storage/postman/api.json
```

### Configuration

Publish the config file if you want to change the route files or prefix:

```bash
php artisan vendor:publish --tag=api-toolkit-config
```

The config contains `route_files` (additional files under `routes/` to load), `prefix` (the URI prefix to include), `group_by` (how to organize requests into Postman folders), and `exclude` (routes to omit). `route_files` defaults to an empty array because Laravel normally loads its route files when the application starts; list only additional files that your application does not already load. Set `prefix` to an empty string to include every registered route.

`group_by` defaults to `controller`. Use `prefix` to group by the first URI segment after the configured prefix, such as `v1` or `v2`, or set it to `none` to keep a flat list. Closure routes grouped by controller use their first URI segment as a fallback.

Use the `exclude` config to omit internal routes. Patterns use `*` as a wildcard, and a route is omitted if any configured name, URI, or middleware pattern matches:

```php
'exclude' => [
    'names' => ['admin.*'],
    'uris' => ['api/internal/*'],
    'middleware' => ['auth:*'],
],
```

### Postman variables

Generated requests use `{{base_url}}` and protected requests use `{{token}}`. Define these variables in a Postman environment before sending requests. For example, set `base_url` to `https://api.example.test` and `token` to a valid access token.

### Documenting parameters

Put `@urlParam`, `@queryParam`, and `@bodyParam` tags in the controller method or route closure docblock. Each tag takes a parameter name, type, description, and optional example. `@urlParam` values and descriptions are matched to `{parameters}` in the route URI:

For routes that use a FormRequest, a `@bodyParam` with an explicit `Example:` overrides the sample inferred from its validation rule. Documented body parameters with examples are also included if they are not in the FormRequest rules. Tags without examples leave inferred values unchanged.

For example, document a request body like this:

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

```php
/**
 * Return one user.
 *
 * @urlParam user integer required The user ID. Example: 42
 * @queryParam include string Related data to include. Example: profile
 */
public function show()
{
    // ...
}
```

### Documenting responses

Add one `@response` tag per example in the controller method or route closure docblock. The tag starts with an HTTP status code followed by a JSON or text body; JSON bodies can span multiple lines:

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

### Testing

From a repository checkout, install the development dependencies once from the package root:

```bash
composer install
```

Then run the tests from the package root. On macOS, Linux, or Git Bash:

```bash
vendor/bin/phpunit --no-coverage
```

On Windows Command Prompt:

```cmd
vendor\bin\phpunit.bat --no-coverage
```

On PowerShell:

```powershell
.\vendor\bin\phpunit --no-coverage
```

CI tests each declared Laravel version with its matching Orchestra Testbench release:

| Laravel | Testbench | CI PHP |
| --- | --- | --- |
| 9 | `^7.50` | 8.0 |
| 10 | `^8.31` | 8.1 |
| 11 | `^9.9` | 8.2 |
| 12 | `^10.2` | 8.5 |
| 13 | `^11.0` | 8.6 |

### Contributing
We welcome contributions! If you have suggestions or improvements, please fork the repository and submit a pull request.
If you find any bugs or want to add a feature, please create an issue on GitHub.


