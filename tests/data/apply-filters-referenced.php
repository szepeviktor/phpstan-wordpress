<?php

declare(strict_types=1);

namespace SzepeViktor\PHPStan\WordPress\Tests;

use function apply_filters;
use function PHPStan\Testing\assertType;

/** This filter is documented in tests/data/hook-docs-canonical.php */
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

/** This filter is documented in tests/data/hook-docs-canonical.php */
$item = apply_filters('referenced_class_filter', null);
assertType('stdClass', $item);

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
