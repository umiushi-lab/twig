<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Tests\Extension;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Markup;
use Twig\Sandbox\SecurityError;
use Twig\Sandbox\SecurityNotAllowedFilterError;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Sandbox\SecurityNotAllowedMethodError;
use Twig\Sandbox\SecurityNotAllowedPropertyError;
use Twig\Sandbox\SecurityPolicy;
use Twig\Sandbox\SourcePolicyInterface;
use Twig\Source;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

/**
 * Tests of the sandbox fixes that were backported from Twig 3.x.
 */
class SandboxBackportTest extends TestCase
{
    /**
     * @dataProvider getUnallowedToStringTests
     */
    public function testUnallowedToString(string $template)
    {
        $twig = $this->getEnvironment(true, $template, ['if', 'do', 'for', 'set'], ['upper', 'join', 'replace', 'format', 'split'], [ToStringObject::class => 'getAnotherFooObject'], [], ['random', 'range', 'my_func']);
        $twig->addFunction(new TwigFunction('my_func', function ($a) { return (string) $a; }));

        $this->assertToStringBlocked($twig);
    }

    public function getUnallowedToStringTests()
    {
        return [
            'simple' => ['{{ obj }}'],
            'object_from_array' => ['{{ arr.obj }}'],
            'object_chain' => ['{{ obj.anotherFooObject }}'],
            'filter' => ['{{ obj|upper }}'],
            'filter_from_array' => ['{{ arr.obj|upper }}'],
            'function' => ['{{ random(obj) }}'],
            'function_from_array' => ['{{ random(arr.obj) }}'],
            'function_and_filter' => ['{{ random(obj|upper) }}'],
            'function_and_filter_from_array' => ['{{ random(arr.obj|upper) }}'],
            'object_chain_and_filter' => ['{{ obj.anotherFooObject|upper }}'],
            'object_chain_and_function' => ['{{ random(obj.anotherFooObject) }}'],
            'concat' => ['{{ obj ~ "" }}'],
            'concat_again' => ['{{ "" ~ obj }}'],
            'object_in_arguments' => ['{{ "__toString"|replace({"__toString": obj}) }}'],
            'object_in_array' => ['{{ [12, "foo", obj]|join(", ") }}'],
            'object_in_array_var' => ['{{ some_array|join(", ") }}'],
            'object_in_array_nested' => ['{{ [12, "foo", [12, "foo", obj]]|join(", ") }}'],
            'object_in_array_var_nested' => ['{{ [12, "foo", some_array]|join(", ") }}'],
            'object_in_array_dynamic_key' => ['{{ {(obj): "foo"}|join(", ") }}'],
            'object_in_array_dynamic_key_nested' => ['{{ {"foo": { (obj): "foo" }}|join(", ") }}'],
            'context' => ['{{ _context|join(", ") }}'],
            'iterator_in_join' => ['{{ iterator|join(", ") }}'],
            'iterator_nested_in_join' => ['{{ iterator_nested|join(", ") }}'],
            'iterator_in_replace' => ['{{ "__toString"|replace(iterator_map) }}'],
            'recursion' => ['{{ recursion|join(", ") }}'],
            'ternary_print' => ['{{ true ? obj : "" }}'],
            'ternary_filter_input' => ['{{ (true ? obj : "")|upper }}'],
            'elvis_filter_input' => ['{{ (obj ?: "")|upper }}'],
            'nullcoalesce_filter_input' => ['{{ (obj ?? "")|upper }}'],
            'nullcoalesce_attribute' => ['{{ arr.obj ?? "" }}'],
            'nullcoalesce_attribute_filter_input' => ['{{ (arr.obj ?? "")|upper }}'],
            'function_arg_with_ternary' => ['{{ random(true ? obj : "") }}'],
            'filter_arg_with_ternary' => ['{{ "%s"|format(true ? obj : "") }}'],
            'matches_in_print' => ['{{ obj matches "/foo/" ? "1" : "0" }}'],
            'equal_in_print' => ['{{ obj == "x" ? "1" : "0" }}'],
            'equal_in_if' => ['{% if obj == "x" %}LEAK{% endif %}'],
            'notequal_in_if' => ['{% if obj != "x" %}LEAK{% endif %}'],
            'spaceship_in_if' => ['{% if (obj <=> "x") == 0 %}LEAK{% endif %}'],
            'less_in_if' => ['{% if obj < "B" %}LEAK{% endif %}'],
            'greater_in_if' => ['{% if obj > "A" %}LEAK{% endif %}'],
            'lessequal_in_if' => ['{% if obj <= "z" %}LEAK{% endif %}'],
            'greaterequal_in_if' => ['{% if obj >= "a" %}LEAK{% endif %}'],
            'concat_left_in_if' => ['{% if obj ~ "" %}LEAK{% endif %}'],
            'concat_right_in_if' => ['{% if "" ~ obj %}LEAK{% endif %}'],
            'range_left' => ['{% for x in obj..1 %}LEAK{% endfor %}'],
            'range_right' => ['{% for x in 1..obj %}LEAK{% endfor %}'],
            'in_array_right' => ['{% if "needle" in [obj] %}LEAK{% endif %}'],
            'in_array_left' => ['{% if obj in ["needle"] %}LEAK{% endif %}'],
            'notin_array_right' => ['{% if "needle" not in [obj] %}LEAK{% endif %}'],
            'notin_array_left' => ['{% if obj not in ["needle"] %}LEAK{% endif %}'],
            'in_iterator_right' => ['{% if "needle" in iterator %}LEAK{% endif %}'],
            'notin_iterator_right' => ['{% if "needle" not in iterator %}LEAK{% endif %}'],
            'do_tag_function_arg' => ['{% do my_func(obj) %}'],
            'do_tag_filter_input' => ['{% do obj|upper %}'],
            'do_tag_concat' => ['{% do obj ~ "" %}'],
            'set_tag_filter_input' => ['{% set _ = obj|upper %}'],
            'set_tag_concat' => ['{% set _ = obj ~ "" %}'],
            'set_tag_array_dynamic_key' => ['{% set _ = {(obj): "v"} %}'],
            'set_tag_array_dynamic_key_nested' => ['{% set _ = {"foo": {(obj): "v"}} %}'],
            'set_tag_array_dynamic_key_object_chain' => ['{% set _ = {(obj.anotherFooObject): "v"} %}'],
            'set_capture_print' => ['{% set _ %}{{ obj }}{% endset %}'],
            'is_empty_in_if' => ['{% if obj is empty %}LEAK{% endif %}'],
            'is_empty_in_print' => ['{{ obj is empty ? "1" : "0" }}'],
            'method_argument' => ['{{ obj.foo(obj.anotherFooObject) }}'],
            'filter_input_in_if' => ['{% if obj|upper == "X" %}LEAK{% endif %}'],
            'filter_arg_in_if' => ['{% if "x"|replace({"x": obj}) == "y" %}LEAK{% endif %}'],
            'function_arg_in_if' => ['{% if not random(obj) %}LEAK{% endif %}'],
            'filter_input_in_for' => ['{% for x in (obj|split(",")) %}LEAK{% endfor %}'],
            'function_arg_in_for' => ['{% for x in [random(obj)] %}LEAK{% endfor %}'],
        ];
    }

    /**
     * @dataProvider getUnallowedToStringThroughArrayUnionTests
     */
    public function testUnallowedToStringThroughArrayUnion(string $template)
    {
        $this->assertToStringBlocked($this->getEnvironment(true, $template, ['if', 'for', 'include', 'extends', 'import', 'from', 'embed'], ['join', 'replace', 'sort'], [], [], ['include', 'block', 'max', 'min']));
    }

    public function getUnallowedToStringThroughArrayUnionTests()
    {
        yield 'join_var' => ['{{ (some_array + [])|join(", ") }}'];
        yield 'join_right' => ['{{ ([] + [obj])|join }}'];
        yield 'join_mapping' => ['{{ ({"k": obj} + {})|join }}'];
        yield 'join_chained' => ['{{ ([] + [] + [obj])|join }}'];
        yield 'replace' => ['{{ "0"|replace([obj] + []) }}'];
        yield 'replace_mapping' => ['{{ "x"|replace({"x": obj} + {}) }}'];
        yield 'in' => ['{% if "foo" in ([obj] + []) %}LEAK{% endif %}'];
        yield 'not_in' => ['{% if "foo" not in ([obj] + []) %}{% else %}LEAK{% endif %}'];
        yield 'in_left' => ['{% if ([obj] + []) in [["foo"]] %}LEAK{% endif %}'];
        yield 'equal' => ['{% if ([obj] + []) == ["foo"] %}LEAK{% endif %}'];
        yield 'not_equal' => ['{% if ([obj] + []) != ["foo"] %}{% else %}LEAK{% endif %}'];
        yield 'less' => ['{% if ([obj] + []) < ["g"] %}LEAK{% endif %}'];
        yield 'greater' => ['{% if ([obj] + []) > ["a"] %}LEAK{% endif %}'];
        yield 'less_equal' => ['{% if ([obj] + []) <= ["g"] %}LEAK{% endif %}'];
        yield 'greater_equal' => ['{% if ([obj] + []) >= ["a"] %}LEAK{% endif %}'];
        yield 'spaceship' => ['{{ ([obj] + []) <=> ["foo"] }}'];
        yield 'nested' => ['{% if ([[obj]] + []) == [["foo"]] %}LEAK{% endif %}'];
        yield 'in_array_literal' => ['{% if [[obj] + []] == [["foo"]] %}LEAK{% endif %}'];
        yield 'ternary_operand' => ['{{ (true ? [obj] + [] : [])|join }}'];
        yield 'nullcoalesce_operand' => ['{{ (null ?? ([obj] + []))|join }}'];
        yield 'elvis_operand' => ['{{ (([obj] + []) ?: [])|join }}'];
        yield 'sort_input' => ['{% for x in ([obj, "a"] + [])|sort %}{% endfor %}'];
        yield 'max_argument' => ['{{ max([obj] + {1: "a"}) is same as("a") ? "1" : "0" }}'];
        yield 'min_argument' => ['{{ min([obj] + {1: "a"}) is same as("a") ? "1" : "0" }}'];
        yield 'include_function' => ['{{ include([obj] + []) }}'];
        yield 'include_tag' => ['{% include [obj] + [] %}'];
        yield 'extends' => ['{% extends [obj] + [] %}'];
        yield 'import' => ['{% import [obj] + [] as m %}'];
        yield 'from' => ['{% from [obj] + [] import m %}'];
        yield 'embed' => ['{% embed [obj] + [] %}{% endembed %}'];
        yield 'block_function' => ['{{ block("content", [obj] + []) }}'];
    }

    /**
     * @dataProvider getUnallowedToStringInTagsAndNamesTests
     */
    public function testUnallowedToStringInTagsAndNames(string $template, bool $strict = false)
    {
        $twig = $this->getEnvironment(true, $template, ['if', 'include', 'extends', 'embed', 'deprecated'], ['to_obj'], [ToStringObject::class => 'getAnotherFooObject'], [], ['block', 'make_obj'], null, ['strict_variables' => $strict]);
        $twig->addFunction(new TwigFunction('make_obj', function () { return new ToStringObject(); }));
        $twig->addFilter(new TwigFilter('to_obj', function () { return new ToStringObject(); }));
        $twig->addTest(new TwigTest('custom', function ($value) { return 'foo' === (string) $value; }));

        $this->assertToStringBlocked($twig);
    }

    public function getUnallowedToStringInTagsAndNamesTests()
    {
        yield 'function return' => ['{{ make_obj() }}'];
        yield 'filter return' => ['{{ "x"|to_obj }}'];
        yield 'dynamic attribute' => ['{{ arr[obj] }}'];
        yield 'dynamic attribute, strict' => ['{{ arr[obj] }}', true];
        yield 'include' => ['{% include obj %}'];
        yield 'extends' => ['{% extends obj %}'];
        yield 'block function, template' => ['{{ block("content", obj) }}'];
        yield 'block function, name' => ['{{ block(obj) }}'];
        yield 'embed' => ['{% embed obj %}{% endembed %}'];
        yield 'dynamic embed' => ['{% embed obj ~ ".twig" %}{% endembed %}'];
        yield 'constant test' => ['{% if "x" is constant(obj) %}LEAK{% endif %}'];
        yield 'custom test' => ['{{ obj is custom ? "yes" : "no" }}'];
        yield 'deprecated' => ['{% deprecated obj %}'];
    }

    public function testUnallowedToStringInAConditionalWithASafeBranch()
    {
        // each branch is printed on its own when only one of them has to be escaped
        $this->assertToStringBlocked($this->getEnvironment(true, '{{ name == "" ? name : obj|raw }}', [], ['raw', 'escape'], [], [], [], null, ['autoescape' => 'html']));
    }

    public function testArrayUnionIsAllowed()
    {
        $twig = $this->getEnvironment(true, '{{ ([1, 2] + [3, 4, 5])|join(",") }}|{{ 1 + 2 }}|{{ -(1 - 3) }}|{{ ([obj] + [])|join }}|{{ "foo" in ([obj] + []) ? "in" : "out" }}|{{ include(["missing"] + {1: "leak"}) }}', [], ['join'], [ToStringObject::class => '__toString'], [], ['include']);

        $this->assertSame('1,2,5|3|2|foo|in|LEAK', $twig->render('index', $this->getParams()));
    }

    /**
     * @dataProvider getHarmlessTests
     */
    public function testTestsThatNeverCastTheirInputAreAllowed(string $test, string $expected)
    {
        $twig = $this->getEnvironment(true, '{{ obj is '.$test.' ? "yes" : "no" }}');

        $this->assertSame($expected, $twig->render('index', $this->getParams()));
    }

    public function getHarmlessTests()
    {
        yield ['defined', 'yes'];
        yield ['null', 'no'];
        yield ['iterable', 'no'];
        yield ['same as(obj)', 'yes'];
    }

    /**
     * @dataProvider getDynamicEmbedParentTests
     */
    public function testCallablesInDynamicEmbedParentAreChecked(string $template, string $exception)
    {
        $twig = $this->getEnvironment(true, $template, ['embed', 'extends']);
        $twig->addFunction(new TwigFunction('leak', function () { return 'leak'; }));

        $this->expectException($exception);
        $twig->render('index');
    }

    public function getDynamicEmbedParentTests()
    {
        yield 'filter' => ['{% embed "LEAK"|lower %}{% endembed %}', SecurityNotAllowedFilterError::class];
        yield 'function' => ['{% embed leak() %}{% endembed %}', SecurityNotAllowedFunctionError::class];
        yield 'nested function' => ['{% embed "" ~ leak() %}{% endembed %}', SecurityNotAllowedFunctionError::class];
    }

    public function testArrayAccessIsCheckedBeforeOffsetExists()
    {
        foreach ([true, false] as $strict) {
            foreach (['{{ o["foo"] }}', '{{ o.foo }}', '{{ o["foo"] ?? "" }}', '{{ o["foo"]|default("") }}'] as $template) {
                $twig = $this->getEnvironment(true, $template, [], ['default'], [], [], [], null, ['strict_variables' => $strict]);
                $this->assertSame('bar', $twig->render('index', ['o' => new \ArrayObject(['foo' => 'bar'])]));

                try {
                    $this->assertSame('', $twig->render('index', ['o' => new ForbiddenArrayAccess()]));
                } catch (SecurityNotAllowedPropertyError $e) {
                    $this->assertSame('foo', $e->getPropertyName());
                }
            }

            $twig = $this->getEnvironment(true, '{{ o["foo"] }}', [], [], [], [], [], null, ['strict_variables' => $strict]);
            try {
                $twig->render('index', ['o' => new ForbiddenArrayAccess()]);
                $this->fail('The property must be checked.');
            } catch (SecurityNotAllowedPropertyError $e) {
                $this->assertSame(ForbiddenArrayAccess::class, $e->getClassName());
            }
        }
    }

    public function testAllowedArrayAccess()
    {
        $twig = $this->getEnvironment(true, '{{ o["foo"] }}{{ n["a"]["b"] }}{{ missing["a"] }}', [], [], [], [PlainArrayAccess::class => ['foo']], [], null, ['strict_variables' => false]);
        $this->assertSame('barc', $twig->render('index', ['o' => new PlainArrayAccess(['foo' => 'bar']), 'n' => ['a' => ['b' => 'c']]]));
    }

    public function testMagicPropertiesAreCheckedBeforeIsset()
    {
        $twig = $this->getEnvironment(true, '{{ o.foo }}');
        $this->expectException(SecurityNotAllowedPropertyError::class);
        $twig->render('index', ['o' => new ForbiddenMagic()]);
    }

    public function testUnallowedAttributesAreNotDefined()
    {
        $twig = $this->getEnvironment(true, '{{ o.foo is defined ? "yes" : "no" }}{{ obj.another is defined ? "yes" : "no" }}');
        $this->assertSame('nono', $twig->render('index', ['o' => new ForbiddenMagic(), 'obj' => new ToStringObject()]));
    }

    /**
     * @dataProvider getMarkupConstructorTests
     */
    public function testMarkupConstructorIsNotAllowed(string $template)
    {
        $markup = new Markup('<b>safe</b>', 'UTF-8');
        try {
            $this->getEnvironment(true, $template, ['set'])->render('index', ['m' => $markup]);
            $this->fail('The constructor must not be callable.');
        } catch (SecurityNotAllowedMethodError $e) {
            $this->assertSame('__construct', $e->getMethodName());
        }
        $this->assertSame('<b>safe</b>', (string) $markup);
    }

    public function getMarkupConstructorTests()
    {
        yield ['{{ m.__construct("x", "UTF-8") }}'];
        yield ['{{ m.__CONSTRUCT("x", "UTF-8") }}'];
        yield ['{% set c %}safe{% endset %}{{ c.__construct("x", "UTF-8") }}'];
    }

    public function testJoinDoesNotExposeTheProperties()
    {
        $twig = $this->getEnvironment(true, '{{ o|join(",") }}', [], ['join']);
        try {
            $output = $twig->render('index', ['o' => new ColumnObject()]);
        } catch (\Throwable $e) {
            $output = $e->getMessage();
        }
        $this->assertStringNotContainsString('column-value', $output);
        $this->assertSame('a||1,2', $this->getEnvironment(false, '{{ "a"|join(",") }}|{{ null|join(",") }}|{{ [1, 2]|join(",") }}')->render('index'));
    }

    /**
     * @dataProvider getSandboxModes
     */
    public function testColumnFilter(bool $sandboxed, bool $sourcePolicy)
    {
        $sourcePolicy = $sourcePolicy ? $this->getSourcePolicy(true) : null;
        $params = ['o' => new ColumnObject(), 'magic' => new ForbiddenMagic()];
        $filters = ['column', 'first', 'keys'];

        $twig = $this->getEnvironment($sandboxed, '{{ [o]|column("bar")|first }}', [], $filters, [], [ColumnObject::class => ['bar']], [], $sourcePolicy);
        $this->assertSame('column-value', $twig->render('index', $params));

        foreach (['[o]|column("bar", "foo")|keys|first' => 'foo', '[o]|column("foo")|first' => 'foo', '[magic]|column("any")|first' => 'any'] as $expression => $property) {
            try {
                $this->getEnvironment($sandboxed, '{{ '.$expression.' }}', [], $filters, [], [ColumnObject::class => ['bar']], [], $sourcePolicy)->render('index', $params);
                $this->fail('The property must be checked.');
            } catch (SecurityNotAllowedPropertyError $e) {
                $this->assertSame($property, $e->getPropertyName());
            }
        }
    }

    public function getSandboxModes()
    {
        yield 'global' => [true, false];
        yield 'source policy' => [false, true];
    }

    /**
     * @dataProvider getArrowTests
     */
    public function testSourcePolicyBlocksCallablesThatAreNotClosures(string $template)
    {
        $filters = ['sort', 'filter', 'map', 'reduce', 'join'];
        $this->assertIsString($this->getEnvironment(false, $template, [], $filters, [], [], [], $this->getSourcePolicy(false))->render('index'));

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('must be a Closure in sandbox mode');
        $this->getEnvironment(false, $template, [], $filters, [], [], [], $this->getSourcePolicy(true))->render('index');
    }

    public function getArrowTests()
    {
        yield 'sort' => ['{{ ["a","b"]|sort("strnatcasecmp")|join }}'];
        yield 'filter' => ['{{ {"a": 0}|filter("max")|join }}'];
        yield 'map' => ['{{ {"a": 1}|map("max")|join }}'];
        yield 'reduce' => ['{{ [1,2]|reduce("max") }}'];
        yield 'in an arrow function' => ['{{ [[2, 1]]|map(v => v|sort("strnatcasecmp")|join)|join }}'];
    }

    public function testSourcePolicyAllowsClosures()
    {
        $twig = $this->getEnvironment(false, '{{ ["b","a"]|sort((a, b) => a < b ? -1 : 1)|join(",") }}', [], ['sort', 'join'], [], [], [], $this->getSourcePolicy(true));
        $this->assertSame('a,b', $twig->render('index'));
    }

    public function testSourcePolicyChecksToStringInIterators()
    {
        $this->assertToStringBlocked($this->getEnvironment(false, '{{ iterator|join(", ") }}', [], ['join'], [], [], [], $this->getSourcePolicy(true)));
    }

    public function testItemsOfAStringableTraversableAreChecked()
    {
        $this->assertToStringBlocked($this->getEnvironment(true, '{{ stringable_iterator|join(", ") }}', [], ['join'], [StringableTraversable::class => ['__toString']]));
    }

    public function testCheckedTraversableKeepsItsIdentity()
    {
        $twig = $this->getEnvironment(true, '{{ show(o) }}', [], [], [StringableTraversable::class => ['__toString']], [], ['show']);
        $o = new StringableTraversable(['a']);
        $twig->addFunction(new TwigFunction('show', function ($v) use ($o) { return $v === $o ? 'same' : 'other'; }));
        $this->assertSame('same', $twig->render('index', ['o' => $o]));
    }

    public function testCheckedGeneratorsKeepTheirItems()
    {
        $twig = $this->getEnvironment(true, '{{ items|pairs }}', [], ['pairs']);
        $twig->addFilter(new TwigFilter('pairs', function ($items) {
            $pairs = [];
            foreach ([1, 2] as $pass) {
                foreach ($items as $key => $value) {
                    $pairs[] = $key.':'.$value;
                }
            }

            return \count($items).'/'.implode(',', $pairs);
        }));
        $items = (function () {
            yield from ['a', 'b'];
            yield from ['c'];
        })();

        $this->assertSame('3/0:a,1:b,0:c,0:a,1:b,0:c', $twig->render('index', ['items' => $items]));
    }

    public function testCyclicTraversable()
    {
        $twig = $this->getEnvironment(true, '{{ count(o) }}', [], [], [], [], ['count']);
        $twig->addFunction(new TwigFunction('count', function ($o) { return $o instanceof CyclicTraversable ? 'ok' : 'ko'; }));
        $this->assertSame('ok', $twig->render('index', ['o' => new CyclicTraversable()]));
    }

    public function testSelfReferencingArrayIsRefused()
    {
        $a = ['a'];
        $a[] = &$a;
        $this->expectException(SecurityError::class);
        $this->getEnvironment(true, '{{ a|join }}', [], ['join'])->render('index', ['a' => $a]);
    }

    public function testNestedSandboxesAreCounted()
    {
        $sandbox = new SandboxExtension(new SecurityPolicy());
        $sandbox->enterSandbox();
        $sandbox->enterSandbox();
        $sandbox->leaveSandbox();
        $this->assertTrue($sandbox->isSandboxed());
        $sandbox->leaveSandbox();
        $this->assertFalse($sandbox->isSandboxed());
    }

    /**
     * @requires PHP 8.1
     */
    public function testSandboxStaysEnabledWhenAnInterleavedRenderLeavesItsSandbox()
    {
        foreach (['{{ suspend() }}{{ include(tpl, sandboxed=true) }}', '{{ suspend() }}{% sandbox %}{% include tpl %}{% endsandbox %}'] as $page) {
            $twig = $this->getEnvironment(false, $page, ['include'], [], [], [], ['include', 'suspend']);
            $twig->setLoader(new ArrayLoader(['page' => $page, 'a' => '{{ suspend() }}', 'b' => '{{ suspend() }}{{ include("c") }}', 'c' => '{{ "c"|upper }}']));
            $twig->addFunction(new TwigFunction('suspend', function () { \Fiber::suspend(); }));

            $level = ob_get_level();
            $a = new \Fiber(function () use ($twig) { return $twig->render('page', ['tpl' => 'a']); });
            $b = new \Fiber(function () use ($twig) { return $twig->render('page', ['tpl' => 'b']); });
            $a->start();
            $b->start();
            $a->resume();
            $b->resume();
            $a->resume();
            $this->assertTrue($a->isTerminated());

            try {
                $b->resume();
                $this->fail('The sandbox must still be enabled.');
            } catch (SecurityNotAllowedFilterError $e) {
                $this->assertSame('upper', $e->getFilterName());
            } finally {
                // the renders share the output buffers of PHP
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
                while (ob_get_level() < $level) {
                    ob_start();
                }
            }
        }
    }

    private function assertToStringBlocked(Environment $twig)
    {
        ToStringObject::$called = 0;
        try {
            $twig->render('index', $this->getParams());
            $this->fail('Calling __toString() must be refused.');
        } catch (SecurityNotAllowedMethodError $e) {
            $this->assertSame(ToStringObject::class, $e->getClassName());
            $this->assertSame('__tostring', $e->getMethodName());
        }
        $this->assertSame(0, ToStringObject::$called);
    }

    private function getParams(): array
    {
        $recursion = [4];
        $recursion[] = new ToStringObject();

        return [
            'name' => 'Fabien',
            'obj' => new ToStringObject(),
            'arr' => ['obj' => new ToStringObject()],
            'some_array' => [5, 6, 7, new ToStringObject()],
            'recursion' => $recursion,
            'iterator' => new \ArrayIterator([1, new ToStringObject()]),
            'iterator_nested' => new \ArrayIterator([new \ArrayIterator([new ToStringObject()])]),
            'iterator_map' => new \ArrayIterator(['__toString' => new ToStringObject()]),
            'stringable_iterator' => new StringableTraversable([new ToStringObject()]),
        ];
    }

    private function getSourcePolicy(bool $enabled): SourcePolicyInterface
    {
        return new class($enabled) implements SourcePolicyInterface {
            private $enabled;

            public function __construct(bool $enabled)
            {
                $this->enabled = $enabled;
            }

            public function enableSandbox(Source $source): bool
            {
                return $this->enabled;
            }
        };
    }

    private function getEnvironment(bool $sandboxed, string $template, array $tags = [], array $filters = [], array $methods = [], array $properties = [], array $functions = [], SourcePolicyInterface $sourcePolicy = null, array $options = []): Environment
    {
        $twig = new Environment(new ArrayLoader(['index' => $template, 'leak' => 'LEAK', 'foo.twig' => 'LEAK']), array_merge(['debug' => true, 'cache' => false, 'autoescape' => false], $options));
        $twig->addExtension(new SandboxExtension(new SecurityPolicy($tags, $filters, $methods, $properties, $functions), $sandboxed, $sourcePolicy));

        return $twig;
    }
}

class ToStringObject
{
    public static $called = 0;

    public function __toString()
    {
        ++self::$called;

        return 'foo';
    }

    public function getAnotherFooObject()
    {
        return new self();
    }
}

class ColumnObject
{
    public $foo = 'column-value-foo';
    public $bar = 'column-value';
}

class PlainArrayAccess implements \ArrayAccess
{
    private $items;

    public function __construct(array $items)
    {
        $this->items = $items;
    }

    public function offsetExists($offset): bool
    {
        return isset($this->items[$offset]);
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->items[$offset];
    }

    public function offsetSet($offset, $value): void
    {
    }

    public function offsetUnset($offset): void
    {
    }
}

class ForbiddenArrayAccess extends PlainArrayAccess
{
    public function __construct()
    {
    }

    public function offsetExists($offset): bool
    {
        throw new \BadMethodCallException('Should not be called.');
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        throw new \BadMethodCallException('Should not be called.');
    }
}

class ForbiddenMagic
{
    public function __get($name)
    {
        throw new \BadMethodCallException('Should not be called.');
    }

    public function __isset($name)
    {
        throw new \BadMethodCallException('Should not be called.');
    }
}

class StringableTraversable implements \IteratorAggregate
{
    private $items;

    public function __construct(array $items)
    {
        $this->items = $items;
    }

    public function __toString()
    {
        return 'stringable-traversable';
    }

    public function getIterator(): \Traversable
    {
        yield from $this->items;
    }
}

class CyclicTraversable implements \IteratorAggregate
{
    public function getIterator(): \Traversable
    {
        yield $this;
    }
}
