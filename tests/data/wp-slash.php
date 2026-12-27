<?php

declare(strict_types=1);

namespace SzepeViktor\PHPStan\WordPress\Tests;

use ArrayObject;
use stdClass;
use Traversable;

use function addslashes_gpc;
use function PHPStan\Testing\assertType;
use function wp_slash;

assertType("''", wp_slash(''));
assertType("'foo'", wp_slash('foo'));
assertType("'foo\\\\\'s bar'", wp_slash("foo's bar"));
assertType("'foo\\\\\'s bar'", addslashes_gpc("foo's bar"));

/** @var string $value */
assertType('string', wp_slash($value));

/** @var lowercase-string $value */
assertType('lowercase-string', wp_slash($value));

/** @var non-empty-string $value */
assertType('non-empty-string', wp_slash($value));

/** @var numeric-string $value */
assertType('numeric-string', wp_slash($value));

/** @var class-string $classString */
assertType('non-falsy-string', wp_slash($classString));

/** @var class-string<stdClass> $genericClassString */
assertType('non-falsy-string', wp_slash($genericClassString));

assertType("'baz'|'foo\\\\\'s bar'", wp_slash(rand(0, 1) === 1 ? 'baz' : "foo's bar"));

assertType("array{who: 'baz', where: 'foo\\\\\'s bar'}", wp_slash(['who' => 'baz', 'where' => "foo's bar"]));

/** @var array{who: 'baz', when: non-falsy-string, where: "foo's bar"} $value */
assertType("array{who: 'baz', when: non-falsy-string, where: 'foo\\\\\'s bar'}", wp_slash($value));

assertType("array{outer: array{inner: 'foo\\\\\'s bar'}}", wp_slash(['outer' => ['inner' => "foo's bar"]]));

$value = rand(0, 1) === 1
    ? ['outer' => ['inner' => "foo's bar"]]
    : ['outer' => ['inner' => 'baz']];
assertType("array{outer: array{inner: 'baz'}}|array{outer: array{inner: 'foo\\\\\'s bar'}}", wp_slash($value));

/** @var array<array{inner: "foo's bar"}> $value */
assertType("array<array{inner: 'foo\\\\\'s bar'}>", wp_slash($value));

// Nested array with multiple items at each depth
assertType(
    "array{level1_a: array{level2_a: 'foo\\\\\'s bar', level2_b: 'level2_b'}, level1_b: array{level2_c: array{level3_a: 'deeper foo\\\\\'s bar', level3_b: 'level3_b'}, level2_d: 'level2_d'}}",
    wp_slash([
        'level1_a' => [
            'level2_a' => "foo's bar",
            'level2_b' => 'level2_b',
        ],
        'level1_b' => [
            'level2_c' => [
                'level3_a' => "deeper foo's bar",
                'level3_b' => 'level3_b',
            ],
            'level2_d' => 'level2_d',
        ],
    ])
);

// Keys are not slashed
assertType("array{\"it's\": 'it\\\\\'s'}", wp_slash(["it's" => "it's"]));

/** @var array<"it's", "it's"> $literalKeyArray */
assertType("array{\"it's\"?: 'it\\\\\'s'}", wp_slash($literalKeyArray));

/** @var array<"a'b"|"c'd", "it's"> $unionKeyArray */
assertType("array<'a\'b'|'c\'d', 'it\\\\\'s'>", wp_slash($unionKeyArray));

/**
 * Open array shapes and general arrays keep their shape and accessories.
 *
 * @param array{ID?: int, post_title: string, ...} $openShape
 * @param array{"it's": "it's", ...}               $openShapeWithQuotedKey
 * @param array<string, string>                    $map
 * @param non-empty-array<int, string>             $nonEmpty
 * @param list<string>                             $list
 * @param non-empty-list<array{id: string}>        $listOfShapes
 * @param array<mixed>                             $ofMixed
 */
function wpSlashShapesAndGeneralArrays(
    array $openShape,
    array $openShapeWithQuotedKey,
    array $map,
    array $nonEmpty,
    array $list,
    array $listOfShapes,
    array $ofMixed
): void {
    assertType('array{ID?: int, post_title: string, ...}', wp_slash($openShape));
    assertType("array{\"it's\": 'it\\\\\'s', ...}", wp_slash($openShapeWithQuotedKey));
    assertType('array<string, string>', wp_slash($map));
    assertType('non-empty-array<int, string>', wp_slash($nonEmpty));
    assertType('list<string>', wp_slash($list));
    assertType('non-empty-list<array{id: string}>', wp_slash($listOfShapes));
    assertType('array<mixed>', wp_slash($ofMixed));
}

/**
 * Non-string, non-array values (including generic objects and object shapes) are left untouched,
 * and shapes are preserved in unions with them.
 *
 * @param int                                   $int
 * @param stdClass                              $object
 * @param ArrayObject<string, "It's">           $genericObject
 * @param object{title: "It's"}                 $objectShape
 * @param array{object: stdClass, no: null}     $holdingObject
 * @param string|int|false                      $scalar
 * @param array{title: string}|stdClass|false   $arrayOrObject
 * @param mixed                                 $mixed
 */
function wpSlashOtherTypes(
    int $int,
    stdClass $object,
    ArrayObject $genericObject,
    object $objectShape,
    array $holdingObject,
    $scalar,
    $arrayOrObject,
    $mixed
): void {
    assertType('int', wp_slash($int));
    assertType('null', wp_slash(null));
    assertType('stdClass', wp_slash($object));
    assertType("ArrayObject<string, 'It\'s'>", wp_slash($genericObject));
    assertType("object{title: 'It\'s'}", wp_slash($objectShape));
    assertType('array{object: stdClass, no: null}', wp_slash($holdingObject));
    assertType('int|string|false', wp_slash($scalar));
    assertType('array{title: string}|stdClass|false', wp_slash($arrayOrObject));
    assertType('mixed', wp_slash($mixed));
}

/**
 * A type alias that refers to itself is slashed at any depth.
 *
 * @phpstan-type SlashBlock array{name: "it's"|null, attrs: SlashValue, inner: list<SlashBlock>}
 * @phpstan-type SlashValue int|"it's"|array<int, SlashValue>
 */
class WpSlashRecursiveTest
{
    /**
     * @param SlashBlock $block
     */
    public function testRecursive(array $block): void
    {
        $slashed = wp_slash($block);
        assertType("'it\\\\\'s'|null", $slashed['name']);
        assertType("'it\\\\\'s'|null", $slashed['inner'][0]['inner'][0]['inner'][0]['name']);
        if (is_string($slashed['attrs'])) {
            assertType("'it\\\\\'s'", $slashed['attrs']);
        }
        if (is_array($slashed['attrs']) && is_string($slashed['attrs'][0])) {
            assertType("'it\\\\\'s'", $slashed['attrs'][0]);
        }
    }
}

/**
 * Template types whose bound can be a string or array are unwrapped to their slashed bound,
 * while non-string/non-array templates and array key templates stay intact.
 *
 * @template TString of string
 * @template TLiteral of "It's"
 * @template TShape of array{title: "It's"}
 * @template TInt of int
 * @template TKey of array-key
 * @template TUnbounded
 *
 * @param TString            $str
 * @param TLiteral           $literal
 * @param TShape             $shape
 * @param TInt               $int
 * @param array<TKey, "It's"> $keyed
 * @param TUnbounded         $unbounded
 */
function wpSlashTemplates(
    string $str,
    string $literal,
    array $shape,
    int $int,
    array $keyed,
    $unbounded
): void {
    assertType('string', wp_slash($str));
    assertType("'It\\\\\'s'", wp_slash($literal));
    assertType("array{title: 'It\\\\\'s'}", wp_slash($shape));
    assertType('TInt of int (function SzepeViktor\PHPStan\WordPress\Tests\wpSlashTemplates(), argument)', wp_slash($int));
    assertType("array<TKey of (int|string) (function SzepeViktor\PHPStan\WordPress\Tests\wpSlashTemplates(), argument), 'It\\\\\'s'>", wp_slash($keyed));
    assertType('mixed', wp_slash($unbounded));
}

/**
 * Callables are not traversed into their signatures and string/array callables lose callability.
 *
 * @param callable(): "It's" $typedCallable
 * @param callable           $bareCallable
 * @param callable-string    $callableString
 */
function wpSlashCallables(callable $typedCallable, callable $bareCallable, string $callableString): void
{
    assertType("array<int, mixed>|(callable(): 'It\'s'&object)|non-falsy-string", wp_slash($typedCallable));
    assertType('array<int, mixed>|callable-object|non-falsy-string', wp_slash($bareCallable));
    assertType('non-falsy-string', wp_slash($callableString));
}

/**
 * Iterables split into slashed arrays and untouched Traversable objects when slashing changes item type.
 *
 * @param iterable<int, "It's"> $literalIterable
 * @param iterable<int, string> $stringIterable
 */
function wpSlashIterables(iterable $literalIterable, iterable $stringIterable): void
{
    assertType("array<int, 'It\\\\\'s'>|Traversable<int, 'It\'s'>", wp_slash($literalIterable));
    assertType('iterable<int, string>', wp_slash($stringIterable));
}
