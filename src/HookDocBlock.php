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
use PhpParser\NodeTraverser;
use PhpParser\ParserFactory;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDoc\ResolvedPhpDocBlock;
use PHPStan\Type\FileTypeMapper;

class HookDocBlock
{
    private const FILTER_FUNCTIONS = [
        'apply_filters',
        'apply_filters_deprecated',
        'apply_filters_ref_array',
    ];

    private const ACTION_FUNCTIONS = [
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
     *     action: array{
     *         exact: array<string, array{text: string, class: string|null, trait: string|null, function: string|null}>,
     *         patterns: list<array{
     *             regex: non-falsy-string,
     *             literal: non-empty-string,
     *             entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     *         }>
     *     },
     *     filter: array{
     *         exact: array<string, array{text: string, class: string|null, trait: string|null, function: string|null}>,
     *         patterns: list<array{
     *             regex: non-falsy-string,
     *             literal: non-empty-string,
     *             entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     *         }>
     *     }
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
        $hookType = self::getHookType($functionCall);
        if ($hookType === null) {
            return null;
        }

        $matcher = self::getHookNameMatcher($functionCall, $scope);
        if ($matcher === null) {
            return null;
        }

        $targetFile = $this->resolveReferencePath($scope->getFile(), $referencePath, $scope);
        if ($targetFile === null) {
            return null;
        }

        $docEntry = $this->findHookDoc($targetFile, $hookType, $matcher);
        if ($docEntry === null) {
            return null;
        }

        return $this->resolveDocEntry($targetFile, $docEntry, $scope);
    }

    /**
     * @return 'action'|'filter'|null
     */
    private static function getHookType(FuncCall $call): ?string
    {
        if (! ($call->name instanceof Name)) {
            return null;
        }

        $name = strtolower($call->name->toString());
        if (in_array($name, self::FILTER_FUNCTIONS, true)) {
            return 'filter';
        }

        if (in_array($name, self::ACTION_FUNCTIONS, true)) {
            return 'action';
        }

        return null;
    }

    /**
     * @param array{text: string, class: string|null, trait: string|null, function: string|null} $docEntry
     */
    private function resolveDocEntry(string $targetFile, array $docEntry, Scope $scope): ResolvedPhpDocBlock
    {
        $docFile = $targetFile;
        $className = $docEntry['class'];
        $traitName = $docEntry['trait'];
        $functionName = $docEntry['function'];

        // FileTypeMapper requires a non-null class name (from its declaring file) whenever a trait name is provided.
        if ($traitName !== null && $className === null) {
            $callerClass = $scope->isInClass() ? $scope->getClassReflection() : null;
            if ($callerClass !== null && array_key_exists($traitName, $callerClass->getTraits(true))) {
                $docFile = $scope->getFile();
                $className = $callerClass->getName();
            } else {
                $traitName = null;
                $functionName = null;
            }
        }

        $resolved = $this->fileTypeMapper->getResolvedPhpDoc(
            $docFile,
            $className,
            $traitName,
            $functionName,
            $docEntry['text']
        );
        if ($resolved->getPhpDocNodes() === [] && trim($docEntry['text']) !== '') {
            return $this->fileTypeMapper->getResolvedPhpDoc(
                null,
                $className,
                $traitName,
                $functionName,
                $docEntry['text']
            );
        }

        return $resolved;
    }

    /**
     * @param 'action'|'filter' $hookType
     * @param array{kind: 'literal'|'pattern', value: string, literal: string} $matcher
     * @return array{text: string, class: string|null, trait: string|null, function: string|null}|null
     */
    private function findHookDoc(string $file, string $hookType, array $matcher): ?array
    {
        $docs = $this->getHookDocs($file)[$hookType];

        if ($matcher['kind'] === 'literal') {
            return self::matchLiteralHook($docs, $matcher['value']);
        }

        return self::matchPatternHook($docs, $matcher['value'], $matcher['literal']);
    }

    /**
     * @param array{
     *     exact: array<string, array{text: string, class: string|null, trait: string|null, function: string|null}>,
     *     patterns: list<array{
     *         regex: non-falsy-string,
     *         literal: non-empty-string,
     *         entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     *     }>
     * } $docs
     * @return array{text: string, class: string|null, trait: string|null, function: string|null}|null
     */
    private static function matchLiteralHook(array $docs, string $name): ?array
    {
        if (isset($docs['exact'][$name])) {
            return $docs['exact'][$name];
        }

        $best = null;
        $anchorLen = -1;
        $ambiguous = false;
        foreach ($docs['patterns'] as $pattern) {
            $literalLen = strlen($pattern['literal']);

            if ($literalLen < $anchorLen || ! self::isAnchorableLiteral($pattern['literal'])) {
                continue;
            }

            if (preg_match($pattern['regex'], $name) !== 1) {
                continue;
            }

            if ($literalLen === $anchorLen) {
                $ambiguous = true;
                continue;
            }

            $best = $pattern['entry'];
            $anchorLen = $literalLen;
            $ambiguous = false;
        }

        return $ambiguous ? null : $best;
    }

    /**
     * @param array{
     *     exact: array<string, array{text: string, class: string|null, trait: string|null, function: string|null}>,
     *     patterns: list<array{
     *         regex: non-falsy-string,
     *         literal: non-empty-string,
     *         entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     *     }>
     * } $docs
     * @return array{text: string, class: string|null, trait: string|null, function: string|null}|null
     */
    private static function matchPatternHook(array $docs, string $regex, string $literal): ?array
    {
        foreach ($docs['patterns'] as $pattern) {
            if ($pattern['regex'] === $regex) {
                return $pattern['entry'];
            }
        }

        if (! self::isAnchorableLiteral($literal)) {
            return null;
        }

        $matches = [];
        foreach ($docs['exact'] as $name => $entry) {
            if (preg_match($regex, $name) !== 1) {
                continue;
            }

            $matches[] = $entry;
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    /**
     * @return array{
     *     action: array{
     *         exact: array<string, array{text: string, class: string|null, trait: string|null, function: string|null}>,
     *         patterns: list<array{
     *             regex: non-falsy-string,
     *             literal: non-empty-string,
     *             entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     *         }>
     *     },
     *     filter: array{
     *         exact: array<string, array{text: string, class: string|null, trait: string|null, function: string|null}>,
     *         patterns: list<array{
     *             regex: non-falsy-string,
     *             literal: non-empty-string,
     *             entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     *         }>
     *     }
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
     *     action: array{
     *         exact: array<string, array{text: string, class: string|null, trait: string|null, function: string|null}>,
     *         patterns: list<array{
     *             regex: non-falsy-string,
     *             literal: non-empty-string,
     *             entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     *         }>
     *     },
     *     filter: array{
     *         exact: array<string, array{text: string, class: string|null, trait: string|null, function: string|null}>,
     *         patterns: list<array{
     *             regex: non-falsy-string,
     *             literal: non-empty-string,
     *             entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     *         }>
     *     }
     * }
     */
    private static function loadHookDocs(string $file): array
    {
        $empty = [
            'action' => [
                'exact' => [],
                'patterns' => [],
            ],
            'filter' => [
                'exact' => [],
                'patterns' => [],
            ],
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

        $collector = new HookDocsCollectorVisitor();
        $traverser = new NodeTraverser();
        $traverser->addVisitor(new HookDocsVisitor());
        $traverser->addVisitor($collector);
        $traverser->traverse($stmts);

        return $collector->getDocs();
    }

    /**
     * @internal
     *
     * @param array{class: string|null, trait: string|null, function: string|null} $context
     * @return array{
     *     hookType: 'action'|'filter',
     *     kind: 'exact',
     *     key: string,
     *     entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     * }|array{
     *     hookType: 'action'|'filter',
     *     kind: 'pattern',
     *     regex: non-falsy-string,
     *     literal: non-empty-string,
     *     entry: array{text: string, class: string|null, trait: string|null, function: string|null}
     * }|null
     */
    public static function extractCanonicalHookCall(FuncCall $call, array $context): ?array
    {
        $hookType = self::getHookType($call);
        if ($hookType === null) {
            return null;
        }

        $args = $call->getArgs();
        $doc = self::getNullableNodeComment($call);
        if (! isset($args[0]) || $doc === null || preg_match(self::REFERENCE_PATTERN, $doc->getText()) === 1) {
            return null;
        }

        $entry = [
            'text' => $doc->getText(),
            'class' => $context['class'],
            'trait' => $context['trait'],
            'function' => $context['function'],
        ];

        $nameExpr = $args[0]->value;
        if ($nameExpr instanceof String_) {
            return [
                'hookType' => $hookType,
                'kind' => 'exact',
                'key' => $nameExpr->value,
                'entry' => $entry,
            ];
        }

        $pattern = self::buildHookNamePattern($nameExpr);
        if ($pattern === null) {
            return null;
        }

        return [
            'hookType' => $hookType,
            'kind' => 'pattern',
            'regex' => $pattern['regex'],
            'literal' => $pattern['literal'],
            'entry' => $entry,
        ];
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

        return ['.*', ''];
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
                $fragment = sprintf('%s.*', $fragment);
            }
        }

        return [$fragment, $literal];
    }

    private function resolveReferencePath(string $currentFile, string $referencePath, Scope $scope): ?string
    {
        if ($this->rootDirectory === '') {
            return null;
        }

        $normalizedRef = str_replace('\\', '/', $referencePath);
        $isRootRelative = strpos($normalizedRef, '/') === 0;
        $relativeRef = ltrim($normalizedRef, '/');

        if ($isRootRelative) {
            return $this->resolveWithinRoot(sprintf('%s/%s', $this->rootDirectory, $relativeRef), $scope);
        }

        $dir = str_replace('\\', '/', dirname($currentFile));
        $rootPrefix = sprintf('%s/', $this->rootDirectory);

        while ($dir === $this->rootDirectory || strpos($dir, $rootPrefix) === 0) {
            $target = $this->resolveWithinRoot(sprintf('%s/%s', $dir, $relativeRef), $scope);
            if ($target !== null) {
                return $target;
            }

            if ($dir === $this->rootDirectory) {
                return null;
            }

            $dir = dirname($dir);
        }

        return $this->resolveWithinRoot(sprintf('%s/%s', $this->rootDirectory, $relativeRef), $scope);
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
    private static function getHookNameMatcher(FuncCall $call, Scope $scope): ?array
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

        $constantStrings = $scope->getType($expr)->getConstantStrings();
        if (count($constantStrings) === 1) {
            $hookName = $constantStrings[0]->getValue();
            return [
                'kind' => 'literal',
                'value' => $hookName,
                'literal' => $hookName,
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
