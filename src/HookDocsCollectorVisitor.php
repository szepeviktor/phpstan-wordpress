<?php

/**
 * Collect canonical hook documentation alongside its enclosing class, trait, and function scope.
 */

declare(strict_types=1);

namespace SzepeViktor\PHPStan\WordPress;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\NodeVisitorAbstract;

/**
 * @internal
 */
final class HookDocsCollectorVisitor extends NodeVisitorAbstract
{
    /**
     * @var array{
     *     exact: array<string, array{text: string, class: string|null, trait: string|null, function: string|null}>,
     *     patterns: list<array{
     *         regex: non-falsy-string,
     *         literal: non-empty-string,
     *         entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     *     }>
     * }
     */
    private array $docs = [
        'exact' => [],
        'patterns' => [],
    ];

    /** @var array<string, bool> */
    private array $seen = [];

    private string $namespace = '';

    /** @var list<string|null> */
    private array $classStack = [];

    /** @var list<string|null> */
    private array $traitStack = [];

    /** @var list<string|null> */
    private array $functionStack = [];

    /**
     * @return array{
     *     exact: array<string, array{text: string, class: string|null, trait: string|null, function: string|null}>,
     *     patterns: list<array{
     *         regex: non-falsy-string,
     *         literal: non-empty-string,
     *         entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     *     }>
     * }
     */
    public function getDocs(): array
    {
        return $this->docs;
    }

    public function enterNode(Node $node): ?Node
    {
        if ($node instanceof Namespace_) {
            $this->namespace = $node->name !== null ? $node->name->toString() : '';
            return null;
        }

        if ($node instanceof Trait_) {
            $this->traitStack[] = $this->qualifyName($node->name !== null ? $node->name->toString() : null);
            return null;
        }

        if ($node instanceof ClassLike) {
            $this->classStack[] = $this->qualifyName($node->name !== null ? $node->name->toString() : null);
            return null;
        }

        if ($node instanceof Function_) {
            $this->functionStack[] = $this->qualifyName($node->name->toString());
            return null;
        }

        if ($node instanceof ClassMethod) {
            $this->functionStack[] = $node->name->toString();
            return null;
        }

        if ($node instanceof FuncCall) {
            $this->recordCall($node);
        }

        return null;
    }

    public function leaveNode(Node $node): ?Node
    {
        if ($node instanceof Namespace_) {
            $this->namespace = '';
        } elseif ($node instanceof Trait_) {
            array_pop($this->traitStack);
        } elseif ($node instanceof ClassLike) {
            array_pop($this->classStack);
        } elseif ($node instanceof Function_ || $node instanceof ClassMethod) {
            array_pop($this->functionStack);
        }

        return null;
    }

    private function qualifyName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        return $this->namespace !== ''
            ? sprintf('%s\\%s', $this->namespace, $name)
            : $name;
    }

    private function recordCall(FuncCall $call): void
    {
        $context = [
            'class' => $this->classStack === [] ? null : $this->classStack[count($this->classStack) - 1],
            'trait' => $this->traitStack === [] ? null : $this->traitStack[count($this->traitStack) - 1],
            'function' => $this->functionStack === [] ? null : $this->functionStack[count($this->functionStack) - 1],
        ];
        $extracted = HookDocBlock::extractCanonicalHookCall($call, $context);

        if ($extracted === null) {
            return;
        }

        if ($extracted['kind'] === 'exact') {
            $this->docs['exact'][$extracted['key']] ??= $extracted['entry'];
            return;
        }

        if (isset($this->seen[$extracted['regex']])) {
            return;
        }

        $this->seen[$extracted['regex']] = true;
        $this->docs['patterns'][] = [
            'regex' => $extracted['regex'],
            'literal' => $extracted['literal'],
            'entry' => $extracted['entry'],
        ];
    }
}
