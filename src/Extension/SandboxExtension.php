<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Extension;

use Twig\NodeVisitor\SandboxNodeVisitor;
use Twig\Sandbox\CheckedIterator;
use Twig\Sandbox\SecurityError;
use Twig\Sandbox\SecurityNotAllowedMethodError;
use Twig\Sandbox\SecurityNotAllowedPropertyError;
use Twig\Sandbox\SecurityPolicyInterface;
use Twig\Sandbox\SourcePolicyInterface;
use Twig\Source;
use Twig\TokenParser\SandboxTokenParser;

final class SandboxExtension extends AbstractExtension
{
    private $sandboxedGlobally;
    private $sandboxed;
    private $policy;
    private $sourcePolicy;
    private $sandboxDepth = 0;

    public function __construct(SecurityPolicyInterface $policy, $sandboxed = false, SourcePolicyInterface $sourcePolicy = null)
    {
        $this->policy = $policy;
        $this->sandboxedGlobally = $sandboxed;
        $this->sourcePolicy = $sourcePolicy;
    }

    public function getTokenParsers()
    {
        return [new SandboxTokenParser()];
    }

    public function getNodeVisitors()
    {
        return [new SandboxNodeVisitor()];
    }

    public function enableSandbox()
    {
        $this->sandboxed = true;
    }

    public function disableSandbox()
    {
        $this->sandboxed = false;
    }

    /**
     * Enters a section sandboxed by the "sandbox" tag or by the "sandboxed" argument of the "include" function.
     *
     * CVE-2026-156287: sections are counted, so that a render leaving its section doesn't disable the sandbox for
     * other renders that run interleaved, for example in fibers.
     *
     * @internal
     */
    public function enterSandbox()
    {
        ++$this->sandboxDepth;
    }

    /**
     * Leaves a section entered with enterSandbox().
     *
     * @internal
     */
    public function leaveSandbox()
    {
        --$this->sandboxDepth;
    }

    /**
     * @internal
     */
    public function hasSourcePolicy(): bool
    {
        return null !== $this->sourcePolicy;
    }

    public function isSandboxed(Source $source = null)
    {
        return $this->sandboxedGlobally || $this->sandboxed || 0 < $this->sandboxDepth || $this->isSourceSandboxed($source);
    }

    public function isSandboxedGlobally()
    {
        return $this->sandboxedGlobally;
    }

    private function isSourceSandboxed(?Source $source): bool
    {
        if (null === $source || null === $this->sourcePolicy) {
            return false;
        }

        return $this->sourcePolicy->enableSandbox($source);
    }

    public function setSecurityPolicy(SecurityPolicyInterface $policy)
    {
        $this->policy = $policy;
    }

    public function getSecurityPolicy()
    {
        return $this->policy;
    }

    public function checkSecurity($tags, $filters, $functions, Source $source = null)
    {
        if ($this->isSandboxed($source)) {
            $this->policy->checkSecurity($tags, $filters, $functions);
        }
    }

    public function checkMethodAllowed($obj, $method, int $lineno = -1, Source $source = null)
    {
        if ($this->isSandboxed($source)) {
            try {
                $this->policy->checkMethodAllowed($obj, $method);
            } catch (SecurityNotAllowedMethodError $e) {
                $e->setSourceContext($source);
                $e->setTemplateLine($lineno);

                throw $e;
            }
        }
    }

    public function checkPropertyAllowed($obj, $property, int $lineno = -1, Source $source = null)
    {
        if ($this->isSandboxed($source)) {
            try {
                $this->policy->checkPropertyAllowed($obj, $property);
            } catch (SecurityNotAllowedPropertyError $e) {
                $e->setSourceContext($source);
                $e->setTemplateLine($lineno);

                throw $e;
            }
        }
    }

    public function ensureToStringAllowed($obj, int $lineno = -1, Source $source = null)
    {
        if ((!\is_object($obj) && !\is_array($obj)) || !$this->isSandboxed($source)) {
            return $obj;
        }

        return $this->doEnsureToStringAllowed($obj, $lineno, $source, new \SplObjectStorage(), 0);
    }

    /**
     * Checks a value and the values it contains, as filters like "join" or "replace" cast the items one by one.
     */
    private function doEnsureToStringAllowed($obj, int $lineno, ?Source $source, \SplObjectStorage $seen, int $depth)
    {
        if (!\is_object($obj) && !\is_array($obj)) {
            return $obj;
        }

        if ($depth > 64) {
            // refuse instead of leaving a part unchecked (an array can contain itself by reference)
            throw new SecurityError('The value is nested too deeply to be checked by the sandbox.', $lineno, $source);
        }

        if (\is_array($obj)) {
            foreach ($obj as $key => $value) {
                $checked = $this->doEnsureToStringAllowed($value, $lineno, $source, $seen, $depth + 1);
                if ($checked !== $value) {
                    // a single-pass iterator has been replaced by its items
                    $obj[$key] = $checked;
                }
            }

            return $obj;
        }

        if (method_exists($obj, '__toString')) {
            try {
                $this->policy->checkMethodAllowed($obj, '__toString');
            } catch (SecurityNotAllowedMethodError $e) {
                $e->setSourceContext($source);
                $e->setTemplateLine($lineno);

                throw $e;
            }
        }

        if (!$obj instanceof \Traversable || isset($seen[$obj])) {
            return $obj;
        }
        $seen[$obj] = true;

        // getIterator() can be called again: check the items and keep the original object
        if ($obj instanceof \IteratorAggregate) {
            foreach ($obj as $value) {
                $this->doEnsureToStringAllowed($value, $lineno, $source, $seen, $depth + 1);
            }

            return $obj;
        }

        // an iterator may be readable only once: read it here, and hand over what has been checked
        $keys = $values = [];
        foreach ($obj as $key => $value) {
            $keys[] = $key;
            $values[] = $this->doEnsureToStringAllowed($value, $lineno, $source, $seen, $depth + 1);
        }

        return method_exists($obj, '__toString') ? $obj : new CheckedIterator($keys, $values);
    }
}

class_alias('Twig\Extension\SandboxExtension', 'Twig_Extension_Sandbox');
