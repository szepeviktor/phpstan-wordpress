<?php

declare(strict_types=1);

namespace SzepeViktor\PHPStan\WordPress\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleLevelHelper;
use SzepeViktor\PHPStan\WordPress\HookDocBlock;
use SzepeViktor\PHPStan\WordPress\HookDocsRule;

/**
 * @extends \PHPStan\Testing\RuleTestCase<\SzepeViktor\PHPStan\WordPress\HookDocsRule>
 */
class HookDocsRuleTest extends \PHPStan\Testing\RuleTestCase
{
    protected function getRule(): Rule
    {
        // getRule() method needs to return an instance of the tested rule
        return new HookDocsRule(
            self::getContainer()->getByType(HookDocBlock::class),
            self::getContainer()->getByType(RuleLevelHelper::class)
        );
    }

    public function testRule(): void
    {
        // first argument: path to the example file that contains some errors that should be reported by HookDocsRule
        // second argument: an array of expected errors,
        // each error consists of the asserted error message, and the asserted error file line
        $this->analyse(
            [
                __DIR__ . '/data/hook-docs.php',
                __DIR__ . '/data/internal-error.php',
            ],
            [
                [
                    'Expected 2 @param tags, found 1.',
                    19,
                ],
                [
                    'Expected 2 @param tags, found 3.',
                    28,
                ],
                [
                    '@param string $one does not accept actual type of parameter: int|string.',
                    40,
                ],
                [
                    '@param string $one does not accept actual type of parameter: int.',
                    50,
                ],
                [
                    '@param tag must not be named $this. Choose a descriptive alias, for example $instance.',
                    79,
                ],
                [
                    'Expected 2 @param tags, found 1.',
                    94,
                ],
                [
                    '@param SzepeViktor\PHPStan\WordPress\Tests\ChildTestClass $one does not accept actual type of parameter: SzepeViktor\PHPStan\WordPress\Tests\ParentTestClass.',
                    131,
                ],
                [
                    '@param string $one does not accept actual type of parameter: string|null.',
                    152,
                ],
                [
                    'One or more @param tags has an invalid name or invalid syntax.',
                    167,
                ],
                [
                    'One or more @param tags has an invalid name or invalid syntax.',
                    203,
                ],
                [
                    'Expected 2 @param tags, found 1.',
                    214,
                ],
            ]
        );
    }

    public function testErrorIdentifiers(): void
    {
        $errors = $this->gatherAnalyserErrors([__DIR__ . '/data/hook-docs.php']);
        $actual = array_map(
            static function (\PHPStan\Analyser\Error $error): array {
                return [$error->getLine(), $error->getIdentifier()];
            },
            $errors
        );

        self::assertSame(
            [
                [19, 'phpstanWP.hookDocs.paramCount'],
                [28, 'phpstanWP.hookDocs.paramCount'],
                [40, 'phpstanWP.hookDocs.paramType'],
                [50, 'phpstanWP.hookDocs.paramType'],
                [79, 'phpstanWP.hookDocs.invalidParamTag'],
                [94, 'phpstanWP.hookDocs.paramCount'],
                [131, 'phpstanWP.hookDocs.paramType'],
                [152, 'phpstanWP.hookDocs.paramType'],
                [167, 'phpstanWP.hookDocs.invalidParamTag'],
                [203, 'phpstanWP.hookDocs.invalidParamTag'],
                [214, 'phpstanWP.hookDocs.paramCount'],
            ],
            $actual
        );
    }

    public function testReferencedDocBlocks(): void
    {
        $this->analyse(
            [
                __DIR__ . '/data/hook-docs-referenced.php',
            ],
            [
                [
                    '@param string $value does not accept actual type of parameter: 123.',
                    19,
                ],
                [
                    'Expected 1 @param tags, found 2.',
                    23,
                ],
                [
                    '@param stdClass $item does not accept actual type of parameter: \'not-an-object\'.',
                    42,
                ],
                [
                    '@param stdClass $item does not accept actual type of parameter: \'not-an-object\'.',
                    54,
                ],
            ]
        );
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [dirname(__DIR__) . '/vendor/szepeviktor/phpstan-wordpress/extension.neon'];
    }
}
