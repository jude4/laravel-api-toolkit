# Changelog

## Unreleased

- Handle object-based FormRequest rules such as Laravel's Password rule when generating request examples.
- Add Laravel 13 and PHP 8.6 to package compatibility support and CI.
- Test the package across its declared Laravel 9–13 compatibility range.
- Add documented HTTP response examples to generated Postman requests.
- Exclude routes from generated collections by name, URI pattern, or middleware.
- Let explicit `@bodyParam` examples override FormRequest-generated samples.
- Group generated requests into Postman folders by controller or URI prefix.
- Use `@urlParam` annotations to generate path variable examples and descriptions.
- Load the package configuration from the location expected by Laravel package tools.
- Honor the configured route prefix and support metadata on controller and closure routes.
- Improve Postman request examples, route parameters, output handling, and command errors.
- Add end-to-end command tests and run them in package-focused CI.
