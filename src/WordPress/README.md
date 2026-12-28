# WordPress

Opt-in set for WordPress projects. A Drupal project never loads it and never needs its stubs.

## Twig

The set holds no Twig rule class. Choosing it adds `site`, the Timber global, to the roots that need no guard in `UnguardedOutputRule`.

`TranslationThemeNameRule` was here in `0.1.0`. It moved to Core in `0.2.0`, because Drupal projects use the same translation convention.

## PHPStan

`wordpress.neon` in the package root registers seven rules. A project includes that file. `phpstan/extension-installer` does not load it (R13.18, R13.21). The rules need no WordPress stub.

| Identifier (`portadesign.wp.`) | Reports |
| --- | --- |
| `articlePostTypesConsistency` | A post type with editor support that `Base::$article_post_types` does not list. |
| `contentFieldsMergeOrder` | `array_merge()` where `$context['content']` is not the last argument. |
| `functionPrefix` | A theme function without the theme prefix. |
| `helpersFormatFieldsPreferred` | A direct `get_field()` call. |
| `helpersFormatLinkThreeArg` | `Helpers::formatLink()` without exactly three arguments. |
| `hookRegistration` | A closure as the second argument of `apply_filters()` or `do_action()`. |
| `rawPostDate` | A read of `->post_date` or `->post_modified`. |

| Parameter (`portadesign.`) | Default | Use |
| --- | --- | --- |
| `themeName` | empty | The text domain. `functionPrefix` needs it. Empty: that rule reports nothing. |
| `themePath` | the current directory | The theme root, for the post type files and the second function prefix. |
| `articlePostTypesExempt` | `[]` | Post types that stay out of `$article_post_types` on purpose. |

Each rule documents its predicate and its doctrine file in its docblock.
