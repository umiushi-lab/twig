<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/**
 * Represents a sandbox node.
 *
 * @author Fabien Potencier <fabien@symfony.com>
 */
class Twig_Node_Sandbox extends Twig_Node
{
    public function __construct(Twig_NodeInterface $body, $lineno, $tag = null)
    {
        parent::__construct(array('body' => $body), array(), $lineno, $tag);
    }

    public function compile(Twig_Compiler $compiler)
    {
        $compiler
            ->addDebugInfo($this)
            ->write("\$sandbox = \$this->env->getExtension('Twig_Extension_Sandbox');\n")
            ->write("\$sandbox->enterSandbox();\n")
            ->write("try {\n")
            ->indent()
            ->subcompile($this->getNode('body'))
            ->outdent()
            // no "finally" before PHP 5.5: PHP 7 errors, then the exceptions of PHP 5
            ->write("} catch (Throwable \$e) {\n")
            ->indent()
            ->write("\$sandbox->leaveSandbox();\n\n")
            ->write("throw \$e;\n")
            ->outdent()
            ->write("} catch (Exception \$e) {\n")
            ->indent()
            ->write("\$sandbox->leaveSandbox();\n\n")
            ->write("throw \$e;\n")
            ->outdent()
            ->write("}\n")
            ->write("\$sandbox->leaveSandbox();\n")
        ;
    }
}

class_alias('Twig_Node_Sandbox', 'Twig\Node\SandboxNode', false);
