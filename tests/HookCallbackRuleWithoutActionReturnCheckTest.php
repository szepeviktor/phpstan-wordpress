<?php

declare(strict_types=1);

namespace SzepeViktor\PHPStan\WordPress\Tests;

use SzepeViktor\PHPStan\WordPress\HookCallbackRule;

/**
 * @extends \PHPStan\Testing\RuleTestCase<\SzepeViktor\PHPStan\WordPress\HookCallbackRule>
 */
class HookCallbackRuleWithoutActionReturnCheckTest extends \PHPStan\Testing\RuleTestCase
{
    private const EXPECTED_ERRORS = [
        ['Filter callback return statement is missing.', 17],
        ['Filter callback return statement is missing.', 18],
        ['Callback expects 1 parameter, $accepted_args is set to 0.', 21],
        ['Callback expects 1 parameter, $accepted_args is set to 2.', 26],
        ['Callback expects 0-1 parameters, $accepted_args is set to 2.', 31],
        ['Callback expects 2 parameters, $accepted_args is set to 1.', 36],
        ['Callback expects 2-4 parameters, $accepted_args is set to 1.', 41],
        ['Callback expects 2-3 parameters, $accepted_args is set to 4.', 46],
        ['Filter callback return statement is missing.', 61],
        ['Callback expects at least 1 parameter, $accepted_args is set to 0.', 70],
        ['Callback expects at least 1 parameter, $accepted_args is set to 0.', 73],
        ['Callback expects 0-3 parameters, $accepted_args is set to 4.', 78],
        ['Callback expects 0 parameters, $accepted_args is set to 2.', 86],
        ['Callback expects 0 parameters, $accepted_args is set to 2.', 89],
    ];

    protected function getRule(): \PHPStan\Rules\Rule
    {
        return self::getContainer()->getByType(HookCallbackRule::class);
    }

    public function testRule(): void
    {
        $this->analyse(
            [
                __DIR__ . '/data/hook-callback.php',
                __DIR__ . '/data/internal-error.php',
            ],
            self::EXPECTED_ERRORS
        );
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [
            dirname(__DIR__) . '/vendor/szepeviktor/phpstan-wordpress/extension.neon',
            __DIR__ . '/hook-callback-no-action-return.neon',
        ];
    }
}
