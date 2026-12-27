<?php

declare(strict_types=1);

namespace SzepeViktor\PHPStan\WordPress\Tests;

use function apply_filters;
use function do_action;

// Valid calls matching referenced docblocks.
/** This filter is documented in tests/data/hook-docs-canonical.php */
apply_filters('referenced_literal_filter', 'ok', 1);

/** This action is documented in tests/data/hook-docs-canonical.php */
do_action('referenced_literal_action', 'save', 42);

// Wrong parameter type against referenced filter docblock.
/** This filter is documented in tests/data/hook-docs-canonical.php */
apply_filters('referenced_literal_filter', 123, 1);

// Wrong parameter count against referenced action docblock.
/** This action is documented in tests/data/hook-docs-canonical.php */
do_action('referenced_literal_action', 'save');

// Unresolved reference (missing file or hook) does not produce an error.
/** This filter is documented in does-not-exist.php */
apply_filters('referenced_literal_filter', 123);

/** This filter is documented in tests/data/hook-docs-canonical.php */
apply_filters('unknown_hook_name', 123);

// Dynamic action and filter sharing the same pattern resolve independently.
$referencedType = 'page';
/** This action is documented in tests/data/hook-docs-canonical.php */
do_action("edit_item_{$referencedType}", 1, new \stdClass());

/** This filter is documented in tests/data/hook-docs-canonical.php */
apply_filters("edit_item_{$referencedType}", 'value', 1);

// Wrong parameter type against the dynamic action (must not match the filter).
/** This action is documented in tests/data/hook-docs-canonical.php */
do_action("edit_item_{$referencedType}", 1, 'not-an-object');

// Non-constant string parameter exercises matchPatternHook() separation.
function testDynamicPatternSeparation(string $dynamicType): void
{
    /** This action is documented in tests/data/hook-docs-canonical.php */
    do_action("edit_item_{$dynamicType}", 1, new \stdClass());

    /** This filter is documented in tests/data/hook-docs-canonical.php */
    apply_filters("edit_item_{$dynamicType}", 'value', 1);

    /** This action is documented in tests/data/hook-docs-canonical.php */
    do_action("edit_item_{$dynamicType}", 1, 'not-an-object');
}
