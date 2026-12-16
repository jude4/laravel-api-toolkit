# Changelog

## Unreleased

- Test the package across its declared Laravel 9–12 compatibility range.
- Add documented HTTP response examples to generated Postman requests.
- Exclude routes from generated collections by name, URI pattern, or middleware.
- Let explicit `@bodyParam` examples override FormRequest-generated samples.
- Group generated requests into Postman folders by controller or URI prefix.
- Use `@urlParam` annotations to generate path variable examples and descriptions.
- Load the package configuration from the location expected by Laravel package tools.
- Honor the configured route prefix and support metadata on controller and closure routes.
- Improve Postman request examples, route parameters, output handling, and command errors.
- Add end-to-end command tests and run them in package-focused CI.
