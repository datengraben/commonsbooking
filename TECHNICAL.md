### Formatter

We adhere to [PHPCS](https://github.com/PHPCSStandards/PHP_CodeSniffer) rules defined in the [phpcs.xml](https://github.com/wielebenwir/commonsbooking/blob/master/.phpcs.xml.dist) rules file, as  it is a mature tool and well established in the Wordpress-Plugin development scene.
A program to apply auto-formattable rules of PHPCS is `phpcbf` and we encourage everyone
to configure this tool in their IDE so that contribution commits consist of properly formatted code.
Both are already in the dev dependencies of the repository code.

We have an automatic check [as Github Action](https://github.com/wielebenwir/commonsbooking/tree/master/.github/workflows/phpcbf-check.yml) in our CI/CD-Pipeline, which prevents code contributions that not adhere to the rules.

#### Ignore formatter revisions

We use .git-blame-ignore-revs to track repo-wide cosmetic refactorings by auto format tools like prettier/phpcbf.
See [Github Documentation](https://docs.github.com/de/repositories/working-with-files/using-files/viewing-and-understanding-files#ignore-commits-in-the-blame-view)

You can also configure your local git so it always ignores the revs in that file:

```bash
git config blame.ignoreRevsFile .git-blame-ignore-revs
```

### API response validation (opis/json-schema)

The REST API responses (Commons API and GBFS) can be validated against the json schemas in `includes/commons-api-json-schema/` and `includes/gbfs-json-schema/`.
The validation uses [opis/json-schema](https://opis.io/json-schema/) (v2), which is only a dev dependency.
It is not part of the plugin distributed via wordpress.org.

- **Unit tests:** every API route test validates the route response against its schema (`CB_REST_Route_UnitTestCase::testResponseMatchesSchema`). Running `composer install` with dev dependencies is enough.
- **Runtime:** a running plugin validates every API response if `WP_DEBUG` is `true` and the unprefixed `\Opis\JsonSchema\Validator` class is loaded. On schema errors the request ends and the errors are printed together with the response. The plugin never loads opis/json-schema itself, you have to make it available, e.g.:
  - in a dev checkout of the plugin (after `composer install` with dev dependencies) via a must-use plugin `wp-content/mu-plugins/cb-api-validation.php`:
    ```php
    <?php
    if ( file_exists( WP_CONTENT_DIR . '/plugins/commonsbooking/vendor/autoload.php' ) ) {
        require_once WP_CONTENT_DIR . '/plugins/commonsbooking/vendor/autoload.php';
    }
    ```
  - or with a site-wide composer setup (e.g. Bedrock) via `composer require --dev opis/json-schema:^2.3`.
- The filter `commonsbooking_api_runtime_validation` (return `false`) disables the runtime validation even if opis/json-schema is loaded.
- The action `commonsbooking_api_validate_response` (`$data`, `$schemaPath`, `$route`) fires for every API response when `WP_DEBUG` is `true` and can be used to plug in a different validator.
