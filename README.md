# Twig 2.16.1 with security fixes, for EC-CUBE 4.0, 4.1 and 4.2

[![tests](https://github.com/umiushi-lab/twig/actions/workflows/tests.yml/badge.svg?branch=eccube4%2F2.16)](https://github.com/umiushi-lab/twig/actions/workflows/tests.yml)

2.16.1 is the last release of Twig 2, and 2.x no longer receives fixes. EC-CUBE 4.0 and 4.1 cannot move to Twig 3, because other packages they use only accept 2.x. This fork keeps 2.16.1 and backports the published security fixes of 3.x.

For Twig 1.34.0 (EC-CUBE 3.0.x), see the [`eccube3/1.34`](https://github.com/umiushi-lab/twig/tree/eccube3/1.34) branch.

## Fixed in 2.16.1-p1

| Advisory | What |
|---|---|
| CVE-2026-46633 | PHP code injection through the template name of `{% use %}` |
| CVE-2026-46628 | The `spaceless` filter marked its input as safe without escaping it |
| CVE-2026-133771 | Autoescape: a variable with the name of a macro import alias of another block or macro was printed unescaped |
| CVE-2026-156285, CVE-2026-156286 | Autoescape: the blocks of `{% embed %}`, macros, and the blocks defined in macros ignored the strategy of the enclosing `{% autoescape %}` tag |
| CVE-2024-51754, CVE-2026-47732, CVE-2026-48806, CVE-2026-48807, CVE-2026-133764, CVE-2026-156288 | Sandbox: `__toString()` reached without being allowed (arguments of filters, functions, tests and methods, comparisons, `in`, arrays and Traversables, dynamic keys, template names, results of operators) |
| CVE-2024-51755 | Sandbox: `ArrayAccess` and `__isset()` ran before the policy check |
| CVE-2026-46636, CVE-2026-46638 | Sandbox: the tag, filter and function allow-list was not checked again for a template that was already loaded |
| CVE-2026-24425 | Sandbox: callables that are not closures were accepted when the sandbox is enabled by a `SourcePolicyInterface` |
| CVE-2026-46635, CVE-2026-48808 | Sandbox: the `column` filter read properties that are not allowed |
| CVE-2026-133767 | Sandbox: a dynamic parent expression of `{% embed %}` was never checked against the policy |
| CVE-2026-133768 | Sandbox: the `join` filter exposed the properties of a non-iterable object |
| CVE-2026-133770 | Sandbox: a template could call the constructor of a `Markup` instance again |
| CVE-2026-156287 | Sandbox: leaving a `{% sandbox %}` tag or a sandboxed `include()` disabled the sandbox for another render running interleaved (fibers) |

Also ported as hardening: the escaping of template names in the HTML profiler dump (CVE-2026-47730).

Not applicable to 2.16.1: CVE-2026-48805 (a file that only exists in 3.x). CVE-2026-46627 is a documentation change upstream.

The sandbox fixes follow the final upstream design rather than each upstream patch, because 2.16 is built differently.

## What changes in sandboxed templates

Templates that are not sandboxed render as before. In a sandboxed template, as in current Twig 3:

- `object.name` on an object that implements `ArrayAccess` now needs the property (or the method behind it) to be in the allowed properties (or methods) of the `SecurityPolicy`. 2.16.1 read it without checking the policy.
- Values passed to filters, functions and comparisons are checked for `__toString()`, including the items of arrays and iterators.
- A disallowed attribute is reported as a property first (`SecurityNotAllowedPropertyError`), and `is defined` is false for it.

The `twig_array_column()` internal function takes the environment as its first argument, as in Twig 3. Templates compiled by the original 2.16.1 are not reused: the cache key is different.

## Install

Requires Composer 2. In the project root:

```
composer require umiushi-lab/twig:^2.16.1
```

The package `replace`s `twig/twig` 2.16.1, so Composer removes the original and every other package keeps working against the same version.

## What this is, and is not

- The base is exactly 2.16.1. Only security fixes are added, on the `eccube4/2.16` branch.
- The original test suite and the ported tests of the fixes run on PHP 7.1, 7.4 and 8.1, with this fork and with the original library.
- This is not an official release of the upstream project and is not supported by its maintainers. Upstream: https://github.com/twigphp/Twig
- Twig 2 には、もう公式の修正が出ません。最後のバージョンのまま、上流の修正だけを移したものです。保守: うみうしラボ
