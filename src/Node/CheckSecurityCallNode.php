<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Node;

use Twig\Compiler;

/**
 * @author Fabien Potencier <fabien@symfony.com>
 */
class CheckSecurityCallNode extends Node
{
    public function __construct(bool $init = false)
    {
        parent::__construct([], ['init' => $init]);
    }

    public function compile(Compiler $compiler)
    {
        if ($this->getAttribute('init')) {
            $compiler->write("\$this->sandbox = \$this->env->getExtension('\Twig\Extension\SandboxExtension');\n");
        }

        // the sandbox state can change between two uses of the same template instance, so this is called when the
        // template is loaded, and each time its body, one of its blocks or one of its macros runs
        $compiler->write("\$this->checkSecurity();\n");
    }
}
