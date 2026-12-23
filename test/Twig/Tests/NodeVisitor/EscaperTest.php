<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

class Twig_Tests_NodeVisitor_EscaperTest extends PHPUnit_Framework_TestCase
{
    public function testAutoescapeTagAroundAnEmbedTagWhenAutoescapingIsDisabled()
    {
        $env = new Twig_Environment(new Twig_Loader_Array(array(
            'index' => '{% autoescape "html" %}{% embed "embedded" %}{% block content %}{{ foo }}{% endblock %}{% endembed %}{% endautoescape %}',
            'embedded' => '{% block content %}{% endblock %}',
        )), array('autoescape' => false));

        $this->assertSame('&lt;br&gt;', $env->render('index', array('foo' => '<br>')));
    }

    public function testTemplatesEmbeddedByAnotherTagUseTheStrategyOfTheEnclosingAutoescapeTag()
    {
        $env = new Twig_Environment(new Twig_Loader_Array(array(
            'index' => "{% autoescape 'css' %}{% embedded %}{{ foo }}{% endembedded %}{% endautoescape %}",
        )));
        $env->addTokenParser(new Twig_Tests_NodeVisitor_EscaperTest_EmbeddedTokenParser());

        $this->assertSame('\3C br\3E ', $env->render('index', array('foo' => '<br>')));
    }

    public function testTemplatesCompiledWhileParsingAnAutoescapeTagKeepTheirOwnStrategy()
    {
        $env = new Twig_Environment(new Twig_Loader_Array(array(
            'index' => '{% autoescape false %}{% load_other %}{% endautoescape %}',
            'other' => '{{ foo }}',
        )));
        $env->addTokenParser(new Twig_Tests_NodeVisitor_EscaperTest_LoadOtherTokenParser($env));

        $env->loadTemplate('index');

        $this->assertSame('&lt;br&gt;', $env->render('other', array('foo' => '<br>')));
    }

    public function testSyntaxErrorInsideAnEmbedTagDoesNotAffectTheNextTemplate()
    {
        $env = new Twig_Environment(new Twig_Loader_Array(array(
            'broken' => "{% autoescape false %}{% embed 'layout' %}{% block content %}{{ foo( }}{% endblock %}{% endembed %}{% endautoescape %}",
            'layout' => '{% block content %}{% endblock %}',
            'index' => "{% embed 'layout' %}{% block content %}{{ foo }}{% endblock %}{% endembed %}",
        )));

        try {
            $env->loadTemplate('broken');
            $this->fail('Compiling the template should fail.');
        } catch (Twig_Error_Syntax $e) {
        }

        $this->assertSame('&lt;br&gt;', $env->render('index', array('foo' => '<br>')));
    }
}

class Twig_Tests_NodeVisitor_EscaperTest_EmbeddedTokenParser extends Twig_TokenParser
{
    public function parse(Twig_Token $token)
    {
        $stream = $this->parser->getStream();
        $stream->expect(Twig_Token::BLOCK_END_TYPE);
        $module = $this->parser->parse($stream, array($this, 'decideEnd'), true);
        $this->parser->embedTemplate($module);
        $stream->expect(Twig_Token::BLOCK_END_TYPE);

        return new Twig_Node_Embed($module->getTemplateName(), $module->getAttribute('index'), null, false, false, $token->getLine(), $this->getTag());
    }

    public function decideEnd(Twig_Token $token)
    {
        return $token->test('endembedded');
    }

    public function getTag()
    {
        return 'embedded';
    }
}

class Twig_Tests_NodeVisitor_EscaperTest_LoadOtherTokenParser extends Twig_TokenParser
{
    private $env;

    public function __construct(Twig_Environment $env)
    {
        $this->env = $env;
    }

    public function parse(Twig_Token $token)
    {
        $this->parser->getStream()->expect(Twig_Token::BLOCK_END_TYPE);
        $this->env->loadTemplate('other');

        return new Twig_Node();
    }

    public function getTag()
    {
        return 'load_other';
    }
}
