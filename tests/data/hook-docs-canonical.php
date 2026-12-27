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
 * Canonical literal filters sharing a common suffix for ambiguity testing.
 *
 * @param string $result Post result.
 */
apply_filters('post_result', 'ok');

/**
 * @param int $result User result.
 */
apply_filters('user_result', 1);

/**
 * Canonical literal action.
 *
 * @param string $name Action name.
 * @param int    $id   Item ID.
 */
do_action('referenced_literal_action', 'save', 42);

class CanonicalHookOwner
{
    public function trigger(): void
    {
        /**
         * Canonical filter inside a class method using self.
         *
         * @param self $instance Owning instance.
         */
        apply_filters('canonical_self_filter', $this);
    }
}

function triggerNamespacedCanonicalHook(CanonicalHookOwner $owner): void
{
    /**
     * Canonical filter inside a namespaced function referencing a same-namespace class.
     *
     * @param CanonicalHookOwner $owner Owning instance.
     */
    apply_filters('canonical_namespaced_function_filter', $owner);
}

trait CanonicalHookTrait
{
    public function triggerTraitHooks(): void
    {
        /**
         * Canonical filter inside a trait.
         *
         * @param string $value Filtered string.
         */
        apply_filters('canonical_trait_filter', 'ok');

        /**
         * Canonical filter inside a trait using self.
         *
         * @param self $instance Using class instance.
         */
        apply_filters('canonical_trait_self_filter', $this);
    }
}

$field = 'title';
/**
 * Canonical dynamic filter sharing a pattern with an action below.
 *
 * @param string $value   Field value.
 * @param int    $item_id Item ID.
 */
apply_filters("edit_item_{$field}", 'value', 1);

$itemType = 'post';
/**
 * Canonical dynamic action sharing a pattern with the filter above.
 *
 * @param int      $item_id Item ID.
 * @param stdClass $item    Item object.
 */
do_action("edit_item_{$itemType}", 1, new stdClass());
