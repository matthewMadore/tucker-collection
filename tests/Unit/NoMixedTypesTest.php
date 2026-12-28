<?php

declare(strict_types=1);

/**
 * Where `mixed` is allowed, both framework contracts:
 *
 * - Laravel's ValidationRule interface declares validate()'s $value as
 *   mixed (it's raw request input), and PHP doesn't let an implementation
 *   narrow a parameter type. The rule checks the value's type before
 *   using it.
 * - Factories' definition() returns array<model-property<Model>, mixed>,
 *   as Laravel's own Factory does: the keys must be the model's real
 *   columns (Larastan checks), the values are anything. Factories only
 *   run in tests, where a wrong value fails a test at once, so an exact
 *   value type there buys little.
 * - Validation rules() return Laravel's own rule-list type,
 *   array<mixed> included: a rule can be a string, a Rule object or a
 *   nested array, and writing every class out instead was just noise.
 */
const ALLOWED_MIXED = [
    'app/Rules/MaxTotalFileSize.php' => 'public function validate(string $attribute, mixed $value, Closure $fail): void',
];

const FACTORIES = 'database/factories/';

const FACTORY_RETURN_TYPE = '/^\* @return array<model-property<\w+>, mixed>$/';

const RULE_LIST_TYPES = [
    '* @return array<string, ValidationRule|array<mixed>|string>',
    '* @return array<string, array<int, ValidationRule|array<mixed>|string>>',
    '* @return array<int, ValidationRule|array<mixed>|string>',
    '* @return array<int, Password|ValidationRule|array<mixed>|string>',
];

test('no PHP file declares a mixed type, apart from interface signatures that require it', function () {
    $root = dirname(__DIR__, 2);
    $found = [];

    foreach (['app', 'bootstrap', 'config', 'database', 'routes', 'tests'] as $directory) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php' || str_contains($file->getPathname(), '/bootstrap/cache/')) {
                continue;
            }

            $path = substr($file->getPathname(), strlen($root) + 1);
            $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES) ?: [];

            foreach ($lines as $number => $line) {
                $allowed = (isset(ALLOWED_MIXED[$path]) && trim($line) === ALLOWED_MIXED[$path])
                    || (str_starts_with($path, FACTORIES) && preg_match(FACTORY_RETURN_TYPE, trim($line)) === 1)
                    || (str_starts_with($path, 'app/') && in_array(trim($line), RULE_LIST_TYPES, true));

                if (preg_match('/\bmixed\b/', $line) === 1 && ! $allowed && $path !== 'tests/Unit/NoMixedTypesTest.php') {
                    $found[] = "{$path}:".($number + 1).': '.trim($line);
                }
            }
        }
    }

    expect($found)->toBe([]);
});
