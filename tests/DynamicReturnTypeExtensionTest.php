<?php

declare(strict_types=1);

namespace SzepeViktor\PHPStan\WordPress\Tests;

use const PHP_VERSION_ID;

class DynamicReturnTypeExtensionTest extends \PHPStan\Testing\TypeInferenceTestCase
{
    /**
     * @return iterable<mixed>
     */
    public function dataFileAsserts(): iterable
    {
        $phpstanVersion = self::getContainer()->getByType(InstalledPhpStanVersion::class);

        if ($phpstanVersion->satisfies('^2.1.18')) {
            // Improved rtrim handling in PHPStan 2.1.18 gives different results
            yield from self::gatherAssertTypes(__DIR__ . '/data/slashit-functions.php');
        }

        if ($phpstanVersion->satisfies('^2.1.39')) {
            // Union types of array shapes (PHPStan 2.1.1) and the keys of get_object_vars() (PHPStan 2.1.39) differ in older versions
            yield from self::gatherAssertTypes(__DIR__ . '/data/wp-parse-args-phpstan-2.1.39.php');
        }

        if (PHP_VERSION_ID >= 80000) {
            // Named arguments are only supported in PHP 8.0 and later
            yield from self::gatherAssertTypes(__DIR__ . '/data/wp-parse-args-named-args.php');
        }

        if (PHP_VERSION_ID >= 80000) {
            // password_hash() throws instead of returning null or false in PHP 8.0 and later
            yield from self::gatherAssertTypes(__DIR__ . '/data/wp-hash-password.php');
        }

        // Include for all supported PHPStan versions
        yield from self::gatherAssertTypes(__DIR__ . '/data/apply-filters.php');
        yield from self::gatherAssertTypes(__DIR__ . '/data/apply-filters-referenced.php');
        yield from self::gatherAssertTypes(__DIR__ . '/data/ApplyFiltersTestClass.php');
        yield from self::gatherAssertTypes(__DIR__ . '/data/esc-sql.php');
        yield from self::gatherAssertTypes(__DIR__ . '/data/normalize-whitespace.php');
        yield from self::gatherAssertTypes(__DIR__ . '/data/shortcode-atts.php');
        yield from self::gatherAssertTypes(__DIR__ . '/data/stripslashes-from-strings-only.php');
        yield from self::gatherAssertTypes(__DIR__ . '/data/wp-parse-args.php');
        yield from self::gatherAssertTypes(__DIR__ . '/data/wp-parse-url.php');
        yield from self::gatherAssertTypes(__DIR__ . '/data/wp-slash.php');
    }

    /**
     * @dataProvider dataFileAsserts
     * @param array<string> ...$args
     */
    public function testFileAsserts(string $assertType, string $file, ...$args): void
    {
        $this->assertFileAsserts($assertType, $file, ...$args);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [
            dirname(__DIR__) . '/vendor/szepeviktor/phpstan-wordpress/extension.neon',
            __DIR__ . '/test-services.neon',
        ];
    }
}
