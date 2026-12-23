<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

class Twig_Tests_Node_SandboxTest extends Twig_Test_NodeTestCase
{
    public function testConstructor()
    {
        $body = new Twig_Node_Text('foo', 1);
        $node = new Twig_Node_Sandbox($body, 1);

        $this->assertEquals($body, $node->getNode('body'));
    }

    public function getTests()
    {
        $tests = array();

        $body = new Twig_Node_Text('foo', 1);
        $node = new Twig_Node_Sandbox($body, 1);

        $tests[] = array($node, <<<EOF
// line 1
\$sandbox = \$this->env->getExtension('Twig_Extension_Sandbox');
\$sandbox->enterSandbox();
try {
    echo "foo";
} catch (Throwable \$e) {
    \$sandbox->leaveSandbox();

    throw \$e;
} catch (Exception \$e) {
    \$sandbox->leaveSandbox();

    throw \$e;
}
\$sandbox->leaveSandbox();
EOF
        );

        return $tests;
    }
}
