<?php

declare(strict_types=1);

namespace SzepeViktor\PHPStan\WordPress\Tests;

use function apply_filters;
use function PHPStan\Testing\assertType;

/** This filter is documented in tests/data/hook-docs-canonical.php */
$value = apply_filters('referenced_literal_filter', 123, 1);
assertType('string', $value);

/** This filter is documented in /tests/data/hook-docs-canonical.php */
$value = apply_filters('referenced_literal_filter', 123, 1);
assertType('string', $value);

/** This filter is documented in hook-docs-canonical.php */
$value = apply_filters('referenced_literal_filter', 123, 1);
assertType('string', $value);

/** This filter is documented in ../data/hook-docs-canonical.php */
$value = apply_filters('referenced_literal_filter', 123, 1);
assertType('string', $value);

/** This filter is documented in tests/data/hook-docs-canonical.php */
$templates = apply_filters('index_template_hierarchy', []);
assertType('list<string>', $templates);

$otherType = 'archive';
/** This filter is documented in tests/data/hook-docs-canonical.php */
$templates = apply_filters("{$otherType}_template_hierarchy", []);
assertType('list<string>', $templates);

/** This filter is documented in tests/data/hook-docs-canonical.php */
$enabled = apply_filters('prefix_bar', false);
assertType('bool', $enabled);

// Empty dynamic fragment matches canonical hook 'prefix_' . $part.
/** This filter is documented in tests/data/hook-docs-canonical.php */
$enabledEmptySuffix = apply_filters('prefix_', false);
assertType('bool', $enabledEmptySuffix);

/** This filter is documented in tests/data/hook-docs-canonical.php */
$item = apply_filters('referenced_class_filter', null);
assertType('stdClass', $item);

// Referenced canonical hook inside a class method preserves `self` context.
/** This filter is documented in tests/data/hook-docs-canonical.php */
$owner = apply_filters('canonical_self_filter', null);
assertType('SzepeViktor\PHPStan\WordPress\Tests\CanonicalHookOwner', $owner);

// Referenced canonical hook inside a namespaced function preserves namespace context.
/** This filter is documented in tests/data/hook-docs-canonical.php */
$fromFunction = apply_filters('canonical_namespaced_function_filter', null);
assertType('SzepeViktor\PHPStan\WordPress\Tests\CanonicalHookOwner', $fromFunction);

// Referenced canonical hook inside a trait resolves without throwing when called outside a class.
/** This filter is documented in tests/data/hook-docs-canonical.php */
$fromTrait = apply_filters('canonical_trait_filter', 123);
assertType('string', $fromTrait);

// Referenced canonical hook inside a trait resolves `self` when called inside a class using the trait.
class CanonicalHookTraitUser
{
    use CanonicalHookTrait;

    public function run(): void
    {
        /** This filter is documented in tests/data/hook-docs-canonical.php */
        $selfFromTrait = apply_filters('canonical_trait_self_filter', null);
        assertType('SzepeViktor\PHPStan\WordPress\Tests\CanonicalHookTraitUser', $selfFromTrait);
    }
}

// Known constant string in dynamic hook name resolves to the exact canonical hook.
$knownKind = 'user';
/** This filter is documented in tests/data/hook-docs-canonical.php */
$userResult = apply_filters("{$knownKind}_result", null);
assertType('int', $userResult);

// Ambiguous dynamic hook name matching multiple literal hooks with different types stays mixed.
function testAmbiguousDynamicReference(string $kind): void
{
    /** This filter is documented in tests/data/hook-docs-canonical.php */
    $ambiguous = apply_filters("{$kind}_result", null);
    assertType('mixed', $ambiguous);
}

// Root-relative path starting with `/` resolves only beneath rootDirectory, not beneath a nearer directory.
/** This filter is documented in /hook-docs-canonical.php */
$notAtRoot = apply_filters('referenced_literal_filter', 'test', 1);
assertType('mixed', $notAtRoot);

// Unanchored dynamic hook "{$first}_{$second}" must not match unrelated hook names.
/** This filter is documented in tests/data/hook-docs-canonical.php */
$unrelated = apply_filters('unrelated_hook', 'test');
assertType('mixed', $unrelated);

// Missing hook in existing file returns mixed.
/** This filter is documented in tests/data/hook-docs-canonical.php */
$missing = apply_filters('nonexistent_hook', 'test');
assertType('mixed', $missing);

// Path traversal outside root directory is blocked.
/** This filter is documented in ../../../etc/passwd */
$outside = apply_filters('referenced_literal_filter', 'test');
assertType('mixed', $outside);
