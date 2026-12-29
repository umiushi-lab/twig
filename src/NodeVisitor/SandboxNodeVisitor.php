<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\NodeVisitor;

use Twig\Environment;
use Twig\Node\BlockNode;
use Twig\Node\CheckSecurityCallNode;
use Twig\Node\CheckSecurityNode;
use Twig\Node\CheckToStringNode;
use Twig\Node\DeprecatedNode;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\ArrowFunctionExpression;
use Twig\Node\Expression\AssignNameExpression;
use Twig\Node\Expression\Binary\ConcatBinary;
use Twig\Node\Expression\Binary\EndsWithBinary;
use Twig\Node\Expression\Binary\EqualBinary;
use Twig\Node\Expression\Binary\GreaterBinary;
use Twig\Node\Expression\Binary\GreaterEqualBinary;
use Twig\Node\Expression\Binary\InBinary;
use Twig\Node\Expression\Binary\LessBinary;
use Twig\Node\Expression\Binary\LessEqualBinary;
use Twig\Node\Expression\Binary\MatchesBinary;
use Twig\Node\Expression\Binary\NotEqualBinary;
use Twig\Node\Expression\Binary\NotInBinary;
use Twig\Node\Expression\Binary\RangeBinary;
use Twig\Node\Expression\Binary\SpaceshipBinary;
use Twig\Node\Expression\Binary\StartsWithBinary;
use Twig\Node\Expression\BlockReferenceExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\GetAttrExpression;
use Twig\Node\Expression\InlinePrint;
use Twig\Node\Expression\MethodCallExpression;
use Twig\Node\Expression\NameExpression;
use Twig\Node\Expression\ParentExpression;
use Twig\Node\Expression\TempNameExpression;
use Twig\Node\Expression\TestExpression;
use Twig\Node\ImportNode;
use Twig\Node\IncludeNode;
use Twig\Node\MacroNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Node\PrintNode;

/**
 * @author Fabien Potencier <fabien@symfony.com>
 */
final class SandboxNodeVisitor extends AbstractNodeVisitor
{
    // tests of the core extension that never cast their input to a string
    private const SAFE_TESTS = [
        'defined' => true,
        'null' => true,
        'none' => true,
        'same as' => true,
        'iterable' => true,
        'even' => true,
        'odd' => true,
        'divisible by' => true,
        'constant' => true,
    ];

    private $inAModule = false;
    private $tags;
    private $filters;
    private $functions;

    protected function doEnterNode(Node $node, Environment $env)
    {
        if ($node instanceof ModuleNode) {
            $this->inAModule = true;
            $this->tags = [];
            $this->filters = [];
            $this->functions = [];

            // the loader casts the parent name to a string, and the expression can run before the display method
            // (when a block or a macro is reached on a template that is already loaded)
            if ($node->hasNode('parent') && $this->isWrappable($node->getNode('parent'))) {
                $node->setNode('parent', new CheckToStringNode($node->getNode('parent'), true));
            }

            return $node;
        } elseif ($this->inAModule) {
            // look for tags
            if ($node->getNodeTag() && !isset($this->tags[$node->getNodeTag()])) {
                $this->tags[$node->getNodeTag()] = $node;
            }

            // look for filters
            if ($node instanceof FilterExpression && !isset($this->filters[$node->getNode('filter')->getAttribute('value')])) {
                $this->filters[$node->getNode('filter')->getAttribute('value')] = $node;
            }

            // look for functions
            if ($node instanceof FunctionExpression && !isset($this->functions[$node->getAttribute('name')])) {
                $this->functions[$node->getAttribute('name')] = $node;
            }

            // the .. operator is equivalent to the range() function
            if ($node instanceof RangeBinary && !isset($this->functions['range'])) {
                $this->functions['range'] = $node;
            }

            // blocks and macros can be reached without going through the display method of their template
            if ($node instanceof BlockNode || $node instanceof MacroNode) {
                $node->setNode('body', new Node([new CheckSecurityCallNode(), $node->getNode('body')]));
            }

            // wrap the expressions that can implicitly call __toString()
            $this->wrapStringCoercedChildren($node);
        }

        return $node;
    }

    protected function doLeaveNode(Node $node, Environment $env)
    {
        if ($node instanceof ModuleNode) {
            $this->inAModule = false;

            $node->setNode('display_start', new Node([new CheckSecurityCallNode(), $node->getNode('display_start')]));
            $node->setNode('constructor_end', new Node([new CheckSecurityCallNode(true), $node->getNode('constructor_end')]));
            $node->setNode('class_end', new Node([new CheckSecurityNode($this->filters, $this->tags, $this->functions), $node->getNode('class_end')]));
        }

        return $node;
    }

    private function wrapStringCoercedChildren(Node $node)
    {
        if ($node instanceof FilterExpression) {
            // the PHP code of a filter, a function, a test or a method can cast anything it receives
            $this->wrapNode($node, 'node');
            $this->wrapChildren($node->getNode('arguments'));
        } elseif ($node instanceof FunctionExpression) {
            $this->wrapChildren($node->getNode('arguments'));
        } elseif ($node instanceof TestExpression) {
            $name = $node->getAttribute('name');
            if (!isset(self::SAFE_TESTS[$name])) {
                $this->wrapNode($node, 'node');
            }
            // the constant test concatenates its arguments into a constant name
            if ((!isset(self::SAFE_TESTS[$name]) || 'constant' === $name) && $node->hasNode('arguments')) {
                $this->wrapChildren($node->getNode('arguments'));
            }
        } elseif ($node instanceof ConcatBinary
            || $node instanceof EqualBinary || $node instanceof NotEqualBinary || $node instanceof SpaceshipBinary
            || $node instanceof GreaterBinary || $node instanceof GreaterEqualBinary
            || $node instanceof LessBinary || $node instanceof LessEqualBinary
            || $node instanceof InBinary || $node instanceof NotInBinary
            || $node instanceof MatchesBinary || $node instanceof RangeBinary
            || $node instanceof StartsWithBinary || $node instanceof EndsWithBinary
        ) {
            $this->wrapNode($node, 'left');
            $this->wrapNode($node, 'right');
        } elseif ($node instanceof GetAttrExpression) {
            $this->wrapNode($node, 'attribute');
            if ($node->hasNode('arguments')) {
                if ($node->getNode('arguments') instanceof ArrayExpression) {
                    $this->wrapChildren($node->getNode('arguments'), 1);
                } else {
                    $this->wrapNode($node, 'arguments');
                }
            }
        } elseif ($node instanceof ArrayExpression) {
            // mapping keys
            $this->wrapChildren($node, 0);
        } elseif ($node instanceof BlockReferenceExpression) {
            // the names of the block and of the template
            $this->wrapNode($node, 'name');
            $this->wrapNode($node, 'template');
        } elseif ($node instanceof IncludeNode || $node instanceof ImportNode || $node instanceof PrintNode || $node instanceof DeprecatedNode) {
            $this->wrapNode($node, 'expr');
        } elseif ($node instanceof InlinePrint) {
            $this->wrapNode($node, 'node');
        }
    }

    /**
     * @param int|null $parity null for all the children, 0 for the keys of an array node, 1 for its values
     */
    private function wrapChildren(Node $node, int $parity = null)
    {
        $i = 0;
        foreach ($node as $name => $_) {
            if (null === $parity || $parity === $i % 2) {
                $this->wrapNode($node, $name);
            }
            ++$i;
        }
    }

    private function wrapNode(Node $node, string $name)
    {
        if (!$node->hasNode($name)) {
            return;
        }

        $expr = $node->getNode($name);
        if ($expr instanceof ArrayExpression) {
            // keep the array visible, as some nodes look at the arrays they are given when they are compiled
            $this->wrapChildren($expr);
        } elseif ($this->isWrappable($expr)) {
            $node->setNode($name, new CheckToStringNode($expr));
        }
    }

    private function isWrappable(Node $expr): bool
    {
        // these always give a string, a Markup instance or a closure
        if (!$expr instanceof AbstractExpression || $expr instanceof CheckToStringNode || $expr instanceof ConstantExpression
            || $expr instanceof BlockReferenceExpression || $expr instanceof ParentExpression
            || $expr instanceof MethodCallExpression || $expr instanceof ArrowFunctionExpression
        ) {
            return false;
        }

        // these are assigned to
        if ($expr instanceof AssignNameExpression || $expr instanceof TempNameExpression) {
            return false;
        }

        // _self is the name of the template
        return !$expr instanceof NameExpression || '_self' !== $expr->getAttribute('name');
    }

    public function getPriority()
    {
        return 0;
    }
}

class_alias('Twig\NodeVisitor\SandboxNodeVisitor', 'Twig_NodeVisitor_Sandbox');
