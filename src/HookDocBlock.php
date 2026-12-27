<?php

/**
 * Resolve the docblock preceding a hook call, including "This filter/action is documented in" references.
 */

declare(strict_types=1);

namespace SzepeViktor\PHPStan\WordPress;

use PhpParser\Comment\Doc;
use PhpParser\Error as PhpParserError;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\ParserFactory;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDoc\ResolvedPhpDocBlock;
use PHPStan\Type\FileTypeMapper;

class HookDocBlock
{
    private const HOOK_FUNCTIONS = [
        'apply_filters',
        'apply_filters_deprecated',
        'apply_filters_ref_array',
        'do_action',
        'do_action_deprecated',
        'do_action_ref_array',
    ];

    private const REFERENCE_PATTERN = '#This (?:filter|action) is documented in (\S+)#';

    protected FileTypeMapper $fileTypeMapper;

    private string $rootDirectory;

    private string $canonicalRootDirectory;

    /**
     * @var array<string, array{
     *     exact: array<string, string>,
     *     patterns: list<array{regex: non-falsy-string, literal: non-empty-string, text: string}>
     * }>
     */
    private array $fileHookDocs = [];

    public function __construct(
        FileTypeMapper $fileTypeMapper,
        ?string $rootDirectory = null
    ) {
        $this->fileTypeMapper = $fileTypeMapper;

        if ($rootDirectory === null || strpos($rootDirectory, 'phar://') === 0) {
            $cwd = getcwd();
            $resolvedRoot = $cwd === false ? '' : $cwd;
        } else {
            $resolvedRoot = $rootDirectory;
        }
        $this->rootDirectory = rtrim(str_replace('\\', '/', $resolvedRoot), '/');

        $canonical = $this->rootDirectory !== '' ? realpath($this->rootDirectory) : false;
        $this->canonicalRootDirectory = $canonical === false
            ? $this->rootDirectory
            : str_replace('\\', '/', $canonical);
    }

    public function getNullableHookDocBlock(FuncCall $functionCall, Scope $scope): ?ResolvedPhpDocBlock
    {
        $comment = self::getNullableNodeComment($functionCall);

        if ($comment === null) {
            return null;
        }

        $code = $comment->getText();

        if (preg_match(self::REFERENCE_PATTERN, $code, $matches) === 1) {
            return $this->resolveReferencedDocBlock($functionCall, $matches[1], $scope);
        }

        return $this->resolveInlineDocBlock($code, $scope);
    }

    private function resolveInlineDocBlock(string $code, Scope $scope): ResolvedPhpDocBlock
    {
        $classReflection = $scope->getClassReflection();
        $traitReflection = $scope->getTraitReflection();

        return $this->fileTypeMapper->getResolvedPhpDoc(
            $scope->getFile(),
            ($scope->isInClass() && $classReflection !== null) ? $classReflection->getName() : null,
            ($scope->isInTrait() && $traitReflection !== null) ? $traitReflection->getName() : null,
            $scope->getFunctionName(),
            $code
        );
    }

    private function resolveReferencedDocBlock(
        FuncCall $functionCall,
        string $referencePath,
        Scope $scope
    ): ?ResolvedPhpDocBlock {
        $matcher = self::getHookNameMatcher($functionCall);
        if ($matcher === null) {
            return null;
        }

        $targetFile = $this->resolveReferencePath($scope->getFile(), $referencePath, $scope);
        if ($targetFile === null) {
            return null;
        }

        $docText = $this->findHookDoc($targetFile, $matcher);
        if ($docText === null) {
            return null;
        }

        $resolved = $this->fileTypeMapper->getResolvedPhpDoc($targetFile, null, null, null, $docText);
        if ($resolved->getPhpDocNodes() === [] && trim($docText) !== '') {
            return $this->fileTypeMapper->getResolvedPhpDoc(null, null, null, null, $docText);
        }

        return $resolved;
    }

    /**
     * @param array{kind: 'literal'|'pattern', value: string, literal: string} $matcher
     */
    private function findHookDoc(string $file, array $matcher): ?string
    {
        $docs = $this->getHookDocs($file);

        if ($matcher['kind'] === 'literal') {
            return self::matchLiteralHook($docs, $matcher['value']);
        }

        return self::matchPatternHook($docs, $matcher['value'], $matcher['literal']);
    }

    /**
     * @param array{
     *     exact: array<string, string>,
     *     patterns: list<array{regex: non-falsy-string, literal: non-empty-string, text: string}>
     * } $docs
     */
    private static function matchLiteralHook(array $docs, string $name): ?string
    {
        if (isset($docs['exact'][$name])) {
            return $docs['exact'][$name];
        }

        $best = null;
        $anchorLen = -1;
        foreach ($docs['patterns'] as $pattern) {
            $literalLen = strlen($pattern['literal']);

            if ($literalLen <= $anchorLen || ! self::isAnchorableLiteral($pattern['literal'])) {
                continue;
            }

            if (preg_match($pattern['regex'], $name) !== 1) {
                continue;
            }

            $best = $pattern['text'];
            $anchorLen = $literalLen;
        }

        return $best;
    }

    /**
     * @param array{
     *     exact: array<string, string>,
     *     patterns: list<array{regex: non-falsy-string, literal: non-empty-string, text: string}>
     * } $docs
     */
    private static function matchPatternHook(array $docs, string $regex, string $literal): ?string
    {
        foreach ($docs['patterns'] as $pattern) {
            if ($pattern['regex'] === $regex) {
                return $pattern['text'];
            }
        }

        if (! self::isAnchorableLiteral($literal)) {
            return null;
        }

        foreach ($docs['exact'] as $name => $text) {
            if (preg_match($regex, $name) === 1) {
                return $text;
            }
        }

        return null;
    }

    /**
     * @return array{
     *     exact: array<string, string>,
     *     patterns: list<array{regex: non-falsy-string, literal: non-empty-string, text: string}>
     * }
     */
    private function getHookDocs(string $file): array
    {
        if (! isset($this->fileHookDocs[$file])) {
            $this->fileHookDocs[$file] = self::loadHookDocs($file);
        }

        return $this->fileHookDocs[$file];
    }

    /**
     * @return array{
     *     exact: array<string, string>,
     *     patterns: list<array{regex: non-falsy-string, literal: non-empty-string, text: string}>
     * }
     */
    private static function loadHookDocs(string $file): array
    {
        $empty = [
            'exact' => [],
            'patterns' => [],
        ];

        if (! is_file($file) || ! is_readable($file)) {
            return $empty;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $code = file_get_contents($file);
        if ($code === false) {
            return $empty;
        }

        $parser = (new ParserFactory())->createForHostVersion();

        try {
            $stmts = $parser->parse($code, new Collecting());
        } catch (PhpParserError $e) {
            return $empty;
        }

        if ($stmts === null) {
            return $empty;
        }

        $traverser = new NodeTraverser();
        $traverser->addVisitor(new HookDocsVisitor());
        $stmts = $traverser->traverse($stmts);

        return self::collectHookDocs($stmts);
    }

    /**
     * @param array<\PhpParser\Node> $stmts
     * @return array{
     *     exact: array<string, string>,
     *     patterns: list<array{regex: non-falsy-string, literal: non-empty-string, text: string}>
     * }
     */
    private static function collectHookDocs(array $stmts): array
    {
        $docs = [
            'exact' => [],
            'patterns' => [],
        ];
        $seen = [];
        $calls = (new NodeFinder())->findInstanceOf($stmts, FuncCall::class);

        foreach ($calls as $call) {
            if (! ($call->name instanceof Name)) {
                continue;
            }

            if (! in_array($call->name->toString(), self::HOOK_FUNCTIONS, true)) {
                continue;
            }

            $args = $call->getArgs();
            $doc = self::getNullableNodeComment($call);
            if (! isset($args[0]) || $doc === null || preg_match(self::REFERENCE_PATTERN, $doc->getText()) === 1) {
                continue;
            }

            $nameExpr = $args[0]->value;
            if ($nameExpr instanceof String_) {
                $docs['exact'][$nameExpr->value] ??= $doc->getText();
                continue;
            }

            $pattern = self::buildHookNamePattern($nameExpr);
            if ($pattern === null || isset($seen[$pattern['regex']])) {
                continue;
            }

            $seen[$pattern['regex']] = true;
            $docs['patterns'][] = [
                'regex' => $pattern['regex'],
                'literal' => $pattern['literal'],
                'text' => $doc->getText(),
            ];
        }

        return $docs;
    }

    /**
     * @return array{regex: non-falsy-string, literal: non-empty-string}|null
     */
    private static function buildHookNamePattern(Expr $expr): ?array
    {
        $parts = self::hookNameRegexParts($expr);
        if ($parts === null || $parts[1] === '') {
            return null;
        }

        return [
            'regex' => sprintf('#^%s$#', $parts[0]),
            'literal' => $parts[1],
        ];
    }

    private static function isAnchorableLiteral(string $literal): bool
    {
        return trim($literal, "-_ \t\n\r\0\x0B") !== '';
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private static function hookNameRegexParts(Expr $expr): ?array
    {
        if ($expr instanceof String_) {
            return [preg_quote($expr->value, '#'), $expr->value];
        }

        if ($expr instanceof Concat) {
            $left = self::hookNameRegexParts($expr->left);
            $right = self::hookNameRegexParts($expr->right);
            if ($left === null || $right === null) {
                return null;
            }

            return [sprintf('%s%s', $left[0], $right[0]), sprintf('%s%s', $left[1], $right[1])];
        }

        if ($expr instanceof InterpolatedString) {
            return self::interpolatedStringRegexParts($expr);
        }

        return ['.+', ''];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function interpolatedStringRegexParts(InterpolatedString $expr): array
    {
        $fragment = '';
        $literal = '';

        foreach ($expr->parts as $part) {
            if ($part instanceof InterpolatedStringPart) {
                $fragment = sprintf('%s%s', $fragment, preg_quote($part->value, '#'));
                $literal = sprintf('%s%s', $literal, $part->value);
            } else {
                $fragment = sprintf('%s.+', $fragment);
            }
        }

        return [$fragment, $literal];
    }

    private function resolveReferencePath(string $currentFile, string $referencePath, Scope $scope): ?string
    {
        if ($this->rootDirectory === '') {
            return null;
        }

        $referencePath = ltrim(str_replace('\\', '/', $referencePath), '/');
        $dir = str_replace('\\', '/', dirname($currentFile));
        $rootPrefix = sprintf('%s/', $this->rootDirectory);

        while ($dir === $this->rootDirectory || strpos($dir, $rootPrefix) === 0) {
            $target = $this->resolveWithinRoot(sprintf('%s/%s', $dir, $referencePath), $scope);
            if ($target !== null) {
                return $target;
            }

            if ($dir === $this->rootDirectory) {
                return null;
            }

            $dir = dirname($dir);
        }

        return $this->resolveWithinRoot(sprintf('%s/%s', $this->rootDirectory, $referencePath), $scope);
    }

    private function resolveWithinRoot(string $candidate, Scope $scope): ?string
    {
        if ($scope instanceof DependencyTracker) {
            $scope->trackFileDependency($candidate);
        }

        if (! is_file($candidate)) {
            return null;
        }

        $canonical = realpath($candidate);
        if ($canonical === false) {
            return null;
        }

        $canonical = str_replace('\\', '/', $canonical);
        $canonicalPrefix = sprintf('%s/', $this->canonicalRootDirectory);

        return strpos($canonical, $canonicalPrefix) === 0 ? $canonical : null;
    }

    /**
     * @return array{kind: 'literal'|'pattern', value: string, literal: string}|null
     */
    private static function getHookNameMatcher(FuncCall $call): ?array
    {
        $args = $call->getArgs();
        if (! isset($args[0])) {
            return null;
        }

        $expr = $args[0]->value;

        if ($expr instanceof String_) {
            return [
                'kind' => 'literal',
                'value' => $expr->value,
                'literal' => $expr->value,
            ];
        }

        $pattern = self::buildHookNamePattern($expr);
        if ($pattern !== null) {
            return [
                'kind' => 'pattern',
                'value' => $pattern['regex'],
                'literal' => $pattern['literal'],
            ];
        }

        return null;
    }

    private static function getNullableNodeComment(FuncCall $node): ?Doc
    {
        /** @var \PhpParser\Comment\Doc|null */
        return $node->getAttribute('latestDocComment');
    }
}
