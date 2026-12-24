# The contract this SDK is built from

`courier/` is a copy of the Courier API contract of `waysdrop-api-spec`: the OpenAPI file, the webhook schemas and the webhook examples. `courier/SOURCE.json` says which commit. `lib/Yaml.php` reads the YAML, so nothing needs to be installed.

Nothing in this folder is in the published package (`.gitattributes`).

- `src/Courier/CourierContract.php`, `CourierTypes.php` and `CourierOperations.php` are made from it. Never edit those files by hand.
- `tests/CourierContractTest.php` checks every method against the contract, and fails when one of those files is out of date.

When the contract changes, one command copies it from a checkout and makes the files:

```bash
php contract/generate.php ../waysdrop-api-spec              # that checkout's HEAD
php contract/generate.php ../waysdrop-api-spec origin/main  # or a ref
php contract/generate.php                                   # only make the PHP files again
```

With Composer installed, `composer contract -- ../waysdrop-api-spec` does the same. Then run the tests.
