<?php

declare(strict_types=1);

namespace SzepeViktor\PHPStan\WordPress\Tests;

use stdClass;

use function apply_filters;
use function do_action;

/**
 * Canonical literal filter.
 *
 * @param string $value The filtered value.
 * @param int    $count Item count.
 */
apply_filters('referenced_literal_filter', 'hello', 1);

$type = 'single';
/**
 * Canonical dynamic filter.
 *
 * @param list<string> $templates Template list.
 */
apply_filters("{$type}_template_hierarchy", ['single.php']);

$part = 'feature';
/**
 * Canonical concat dynamic filter.
 *
 * @param bool $enabled Whether enabled.
 */
apply_filters('prefix_' . $part, true);

$first = 'a';
$second = 'b';
/**
 * Unanchored dynamic filter (only separator literal).
 *
 * @param int $value Value.
 */
apply_filters("{$first}_{$second}", 1);

/**
 * Canonical filter with imported class type.
 *
 * @param stdClass $item Item object.
 */
apply_filters('referenced_class_filter', new stdClass());

/**
 * Canonical literal action.
 *
 * @param string $name Action name.
 * @param int    $id   Item ID.
 */
do_action('referenced_literal_action', 'save', 42);
