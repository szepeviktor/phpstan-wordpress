<?php

/**
 * Set return type of wp_slash() and addslashes_gpc().
 */

declare(strict_types=1);

namespace SzepeViktor\PHPStan\WordPress;

use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Type\Accessory\AccessoryNonFalsyStringType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\CallableType;
use PHPStan\Type\ClassStringType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\Generic\TemplateType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\IterableType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeTraverser;
use Traversable;

class WpSlashDynamicFunctionReturnTypeExtension implements \PHPStan\Type\DynamicFunctionReturnTypeExtension
{
    use NormalizedArguments;

    public function isFunctionSupported(FunctionReflection $functionReflection): bool
    {
        return in_array(
            $functionReflection->getName(),
            [
                'addslashes_gpc',
                'wp_slash',
            ],
            true
        );
    }

    /**
     * @see https://developer.wordpress.org/reference/functions/addslashes_gpc/
     * @see https://developer.wordpress.org/reference/functions/wp_slash/
     */
    public function getTypeFromFunctionCall(FunctionReflection $functionReflection, FuncCall $functionCall, Scope $scope): ?Type
    {
        $args = $this->getNormalizedFunctionArgs($functionReflection, $functionCall, $scope);

        if ($args === null || ! isset($args[0]) || $args[0]->unpack) {
            return null;
        }

        return $this->addSlashes($scope->getType($args[0]->value));
    }

    private function addSlashes(Type $type): Type
    {
        return TypeTraverser::map(
            $type,
            function (Type $type, callable $traverse): Type {
                if ($type instanceof ConstantStringType) {
                    return new ConstantStringType(addslashes($type->getValue()));
                }

                if ($type instanceof ClassStringType) {
                    return new IntersectionType([new StringType(), new AccessoryNonFalsyStringType()]);
                }

                // Non-string, non-array values (including objects) are left untouched at runtime.
                if ($type->isString()->no() && $type->isArray()->no()) {
                    return $type;
                }

                if ($type instanceof TemplateType) {
                    return $this->addSlashes($type->getBound());
                }

                if ($type instanceof CallableType) {
                    return self::slashCallable($type);
                }

                if ($type instanceof IterableType) {
                    return $this->slashIterable($type);
                }

                // Preserve key types on general arrays (including template keys and literal keys).
                if ($type instanceof ArrayType) {
                    return $this->slashArray($type);
                }

                return $traverse($type);
            }
        );
    }

    private static function slashCallable(CallableType $type): Type
    {
        return TypeCombinator::union(
            TypeCombinator::intersect($type, new ObjectWithoutClassType()),
            new IntersectionType([new StringType(), new AccessoryNonFalsyStringType()]),
            new ArrayType(new IntegerType(), new MixedType())
        );
    }

    private function slashIterable(IterableType $type): Type
    {
        $slashedItemType = $this->addSlashes($type->getItemType());

        if ($slashedItemType->equals($type->getItemType())) {
            return $type;
        }

        return TypeCombinator::union(
            new ArrayType($type->getKeyType(), $slashedItemType),
            new GenericObjectType(Traversable::class, [$type->getKeyType(), $type->getItemType()])
        );
    }

    private function slashArray(ArrayType $type): Type
    {
        $slashedItemType = $this->addSlashes($type->getItemType());

        if ($slashedItemType->equals($type->getItemType())) {
            return $type;
        }

        return new ArrayType($type->getKeyType(), $slashedItemType);
    }
}
