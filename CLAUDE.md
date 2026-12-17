# ContentBlocks — Page Builder Modulaire pour Symfony

## Objectif

ContentBlocks est un page builder modulaire conçu pour Symfony.
Il permet de construire des zones de contenu composées de sections, colonnes et blocs,
avec une architecture extensible basée sur un système de types de blocs.
L'entité `ContentArea` est un conteneur générique de sections, attachable à n'importe quelle entité applicative (page, produit, catégorie, etc.).

**Vendor Packagist** : `klehm`

## Structure Monorepo

```
content-blocks/
├── packages/
│   ├── content-blocks/          # Package principal : entités, UI admin, formulaires
│   │   ├── src/                 # PHP (Bundle, entités, controllers)
│   │   ├── assets/
│   │   │   ├── controllers/     # Stimulus controllers
│   │   │   └── test/            # Vitest (unit) + Playwright (e2e)
│   │   ├── config/              # Services, routes
│   │   ├── templates/           # Twig components
│   │   ├── composer.json        # PHP deps
│   │   └── package.json         # JS deps (vitest, playwright)
│   ├── content-blocks-kit/      # ~19 blocs prêts à l'emploi, autonomes (kit.css)
│   ├── content-blocks-i18n/     # Traduction de contenu (satellite, table à part)
│   ├── content-blocks-media/    # Media library (satellite, cb_media table)
│   └── content-blocks-seo/      # SEO audit panel in the builder (satellite, no table)
│
├── apps/
│   ├── content-blocks-sandbox/          # App Symfony de dev/test (fixture Playwright)
│   ├── content-blocks-encore-sandbox/   # App Symfony 6.4 + Webpack Encore (fixture Playwright, install path)
│   └── content-blocks-sylius-sandbox/   # App Sylius de dev/test
│
├── composer.json                # Composer racine avec repositories path
└── CLAUDE.md                    # Cette documentation
```

## Publication & Monorepo Split

Ce projet est un **monorepo**. Les packages sont publiés séparément sur Packagist via [splitsh/lite](https://github.com/splitsh/lite).

- **Repo principal** : `github.com/klehm/content-blocks-project` (monorepo, on travaille ici)
- **Repos read-only** (générés automatiquement par la CI) :
  - `github.com/klehm/content-blocks` → miroir de `packages/content-blocks/`
  - `github.com/klehm/content-blocks-kit` → miroir de `packages/content-blocks-kit/`
  - `github.com/klehm/content-blocks-i18n` → miroir de `packages/content-blocks-i18n/`
  - `github.com/klehm/content-blocks-media` → miroir de `packages/content-blocks-media/`
  - `github.com/klehm/content-blocks-seo` → miroir de `packages/content-blocks-seo/`

Les utilisateurs installent via Composer normalement :
```bash
composer require klehm/content-blocks klehm/content-blocks-kit
composer require klehm/content-blocks-i18n   # optionnel : contenu multilingue
composer require klehm/content-blocks-seo    # optional: SEO audit in the builder
```

Les contributeurs clonent le monorepo et ont tout (packages + sandboxes + tests).

### Règles de split
- Chaque push sur `main` déclenche le split CI
- Les tags (ex: `v1.0.0`) sont propagés aux repos read-only
- Les sandboxes (`apps/`) ne sont **pas** publiées

## Prérequis Techniques

- PHP >= 8.2 (PHP 8.4+ requis pour Symfony 8.0), with `pdo_mysql` or `pdo_pgsql`
- MySQL 8.0+ or PostgreSQL 16 (CI runs the browser suite on both)
- Symfony 6.4 LTS, 7.x ou 8.x
- Composer 2.x
- Node.js >= 18 (pour les assets Stimulus et les tests JS)

## Conventions

### Language
- **Everything written on this repo is in English**: commit messages, pull request titles and bodies, documentation, CHANGELOG entries, and code comments (inline, PHPDoc, JSDoc, Twig).
- Files written in French before this rule stay as they are — it applies to what gets written from now on, not to a retro-translation of the repo.

### Comments — a budget, and one home per rationale

**Max 2 prose lines per comment block, max 80 columns.** Applies to PHP, JS,
Twig and CSS under `packages/`. Prose is what precedes the first `@tag`;
everything from there on is annotation and is exempt from the line count — the
continuation lines of a wrapped `array{…}` shape included. The 80 columns apply
to every comment line, annotations too, which is why long array shapes are
written multi-line (PHPStan parses them either way).

A class docblock says what the class is and for whom, in two lines. The long
*why* — the bug it prevents, the trap the next reader will step in — goes to
`docs/guide/`, and the docblock carries a `@see docs/guide/x.md` pointer to it.

The rule exists because the rationale was being written four or five times over
(source docblock, `docs/guide/`, `CLAUDE.md`, CHANGELOG, test names), and the
source copy was always the longest of them. Five copies drift, and a docblock
that lies is worse than one that is absent. One home, pointers from everywhere
else.

An inline comment earns its line only where the code reads as wrong without it.
Never paraphrase the next statement.

**Tests keep the 80 columns but not the two prose lines.** A comment on a test
usually names the case it pins, and that is the comment's whole job — the
duplication the budget exists to stop lives in the code under test, not in the
sentence saying which behaviour is being held. Rationale that belongs to the
implementation still belongs in `docs/internals/`, not restated in a test.

Enforced by `.claude/hooks/comment-budget.sh` (PostToolUse on Write/Edit), which
only reports blocks overlapping lines changed since HEAD — editing a file that
predates the rule does not resurface its whole backlog.

The rationale lives in **[docs/internals/](docs/internals/)**, which is excluded
from the VitePress build (`srcExclude`): maintainer documentation, not part of
the published site. Integrator-facing material still belongs in `docs/guide/`.
`docs/scripts/check-internal-links.sh` runs in CI so a pointer cannot rot — a
pointer that no longer lands is the same failure as a docblock that lies.

### Nommage
- **Namespace PSR-4** : `ContentBlocks\` (package principal), `ContentBlocks\Kit\` (kit de blocs)
- **Bundle** : `ContentBlocksBundle` (principal), `ContentBlocksKitBundle` (kit)
- **Entités** : singulier, dans le namespace `Entity`
- **Blocs** : suffixe `Block` (ex: `TextBlock`), implémentent `BlockTypeInterface`
- **Vendor Packagist** : `klehm`

### Architecture & responsabilités
- **content-blocks** : package unique contenant les entités Doctrine (`ContentArea`, `Section`, `Column`, `Block`), le système de blocs (`BlockTypeInterface`, `AsContentBlock`, `BlockTypeRegistry`, `BlockTypeCompilerPass`), l'UI admin (Live Components, Stimulus), et le `ContentAreaType` (FormType Symfony)
- **content-blocks-i18n** : satellite de traduction de contenu. **Une seule mise en page, des valeurs par locale** — sections/colonnes/ordre/styling restent partagés, seuls les champs tagués `cb_translatable` changent de langue. Stockage en **table à part** (`cb_block_translation`, une ligne par bloc × locale, map plate `chemin de champ → valeur`), choisi contre l'enveloppe dans `Block.data` parce qu'un site multilingue se pilote depuis une vue d'avancement qu'une enveloppe opaque ne peut pas produire. Les entrées de collection sont clés par leur `_id`, jamais par position. **Le coût de la table à part, c'est que rien ne transporte les lignes gratuitement** : le clone passe par `BlockCloneObserverInterface`, l'export/import par `ContentAreaTransferExtensionInterface` (`TranslationTransferExtension` → fragment `extensions."content-blocks/i18n"`, valeurs + digests par bloc et par locale, digests **transportés jamais recalculés**, écriture en draft) ; templates and the clipboard through the core's `SnapshotExtensionInterface` (`TranslationSnapshotExtension`, same key, paths stored **by position** — `items[#1].label` — since a paste re-mints entry ids, restored through `TranslationWriter::restore()` with digests carried). Fallback **par champ** (une page à moitié traduite est incomplète, pas cassée) ; an opt-in chain `content_blocks_i18n.fallbacks` (`{ fr_CA: fr }`, empty by default, not transitive, ignored by progress; a host aliases `LocaleFallbacksProviderInterface` to supply it, like `TargetLocalesProviderInterface`) reads other targets before the source ; `content_blocks_i18n.fallback_lang` (opt-in, it changes the public markup) gives text shown in another language than the page's its `lang`: the resolver records each value's locale, `FallbackLanguageMarker` writes `_lang` (field → tag) into the object holding a fallen-back text field, read by the core Twig `cb_lang(object, 'field')` in views (the kit's do), or `_block_lang` when the whole block fell back to one locale, put on the wrapper by `FallbackLanguageDecorator` (any view, no template change); never stored. Rationale: [docs/internals/i18n.md#the-language-of-a-fallback](docs/internals/i18n.md#the-language-of-a-fallback) ; les traductions s'écrivent en **draft** et suivent le Publish/Discard de la zone. A translation-only change lights the builder's Publish (core `UnpublishedChangesProviderInterface` → `TranslationDrafts`; templates call `cb_has_unpublished_changes(area)`, not `area.hasUnpublishedChanges`), and the workbench has *Publish EN* / *Discard* for its language (`LocalePublishController`, `PublishContext::withLocales()`), **refused with 409 `source_unpublished` while the area has a draft of its own**, which it would put live. Rationale: [docs/internals/i18n.md#publishing-one-language](docs/internals/i18n.md#publishing-one-language). The builder's own Publish / *Revert to published* hold a language back too: with a pending translation they open a dialog (core `LocaleDraftsProviderInterface` → `TranslationLocaleDrafts`, read on click from `GET /area/{id}/publish-scope`), every language ticked by default, and send an optional `{"locales": [...]}` body (absent = every locale, `[]` = `sourceOnly()`). No provider or nothing pending → the buttons behave exactly as before (Discard keeps its `confirm()`). Registered behind `interface_exists()` until the i18n core floor moves to `^1.5`. Rationale: [docs/internals/publishing.md#choosing-the-locales-from-the-builder](docs/internals/publishing.md#choosing-the-locales-from-the-builder). Trois états — traduit / **périmé** / manquant — la péremption étant détectée par un digest du texte source stocké à côté de la traduction. Seam de traduction automatique **par lot** (`TranslationProviderInterface`) : **aucun moteur livré** — où part le texte d'une page est une décision de l'hôte, pas une dépendance transitive d'un page builder ; la sandbox porte un seul exemple, `pseudo` (hors-ligne, déterministe) — aucun SDK vendeur nulle part. Sans provider enregistré, le workbench n'affiche **aucune** affordance de traduction auto (pas de ⚡, pas de « traduire la page », pas de sélecteur), et un provider dont `supports()` refuse la paire de langues est écarté pour cette page. Commandes `content-blocks:i18n:{status,translate}`, API HTTP sous `/_content-blocks/i18n` **par défaut** — le point de montage appartient à l'hôte : `config/routes/bare.php` porte les routes sans préfixe (la sandbox les monte sous `/admin/translations` pour qu'un seul `firewall.pattern` les couvre), `config/routes.php` garde le défaut. Les **noms** de routes sont identiques dans les deux cas et le workbench génère chaque URL appelée par son JS avec `path()` : rien ne code un chemin en dur. **Le workbench** (`…/workbench/{id}/{locale}`) est une **page autonome rendue par le package**, pas un panneau du builder : l'unité de travail est la page, pas le bloc. Rangées rendues côté serveur (on tape dès le premier paint), sauvegardes **debouncées et groupées par bloc** (+ flush `keepalive` au unload), preview qui **réactualise un seul bloc** (scroll et état JS survivent), champ de traduction à la **hauteur du texte source** (grille 2 colonnes + `align-items: stretch`, aucune mesure en JS). La preview charge l'URL du resolver de l'hôte avec `?cb_preview=1&cb_chrome=0&cb_locale=` : `cb_chrome=0` est un flag **core** (contenu draft, zéro chrome d'édition), et la locale est transformée en locale de requête par `PreviewLocaleListener` — uniquement sur une requête `cb_preview=1` **d'une session qui a ouvert le workbench** (marqueur de session posé par la page du workbench, après `canEdit()`), donc jamais un moyen de changer la langue d'une page publique. Pas de controller Stimulus : CSS/JS servis par le package (`/_content-blocks/i18n/asset/*`), donc rien à déclarer dans `controllers.json` et rien à recompiler. Helpers Twig `cb_i18n_workbench_url()` / `cb_i18n_locales()` / `cb_i18n_progress()` pour lier depuis l'admin de l'hôte. `cb_i18n_hreflang(area)` prints the `<link rel=alternate hreflang>` tags (absolute, `x-default` = source) from `LocalizedPageUrlResolverInterface`; `cb_i18n_alternates(area)` returns the data. The workbench's back arrow goes through `WorkbenchBackUrlResolverInterface` (default: the page URL), and its topbar links each language's published page once the host implements `LocalizedPageUrlResolverInterface` (default returns `null` → no links; `content_blocks_i18n.workbench.public_links` hides them). The bundle does **not** prepend a Twig path: doing so put the package ahead of `templates/bundles/ContentBlocksI18nBundle/` and silently disabled host overrides. **Tab titles** of a section shown as tabs or as an accordion are translated too, in a sibling table `cb_column_translation` (same payload via the `TranslationPayload` trait), rendered through the core seam `ColumnSettingsResolverInterface`, copied through `ColumnCloneObserverInterface`, exported under `extensions."content-blocks/i18n".columns` keyed `s{i}.c{j}`; the workbench lists them as `column-{id}` entries (no render route: an edit reloads the preview), and a blank translation falls back to the source. **Sections shown as tabs** likewise: title + subtitle (`tabTitle`/`tabSubtitle`, only while `tab` is true, only those set) in `cb_section_translation`, through the core seams `SectionSettingsResolverInterface` / `SectionCloneObserverInterface` (behind `interface_exists()`), snapshot fragment `section` (reached through the columns), export `sections.s{i}`, workbench entries `section-{id}`. Rationale: [docs/internals/i18n.md#section-tabs-are-translated-beside-the-section](docs/internals/i18n.md#section-tabs-are-translated-beside-the-section). Each workbench row has a copy-source arrow (`data-act="copySource"`, saved like typing). **Localized media**: the kit tags `src` (image, gallery, card, video) and `poster` (video); a file field (widget `image`/`video`, found up the upload type's parent chain) is *shared* while missing — out of `TranslationProgress`, no new `FieldStatus` case (frozen) — never sent to a provider, uploaded in the workbench through the core's `content_blocks_upload`, and checked by the writer (`MediaPath`: scheme-less or http(s), blank clears). Rationale: [docs/internals/i18n.md#localized-media](docs/internals/i18n.md#localized-media). **Link fields** (core `LinkType`, widget `link`, gated on `class_exists()`) follow the media rule: shared while missing, out of the machine batch, no `_lang`, blank clears, a malformed `cb-link:` refused (`invalid_link`); the workbench row has the builder's page search (`WorkbenchLinks` resolves the page's references in one batch, PREVIEW, target locale). Rationale: [docs/internals/i18n.md#link-fields](docs/internals/i18n.md#link-fields). Collection entry ids are minted at block creation, template insertion and import too (`CollectionIdBackfiller`): before, a block added and never edited was invisible to the workbench. Le package a ses propres PHPUnit **et** Vitest. Spec d'origine : [docs/internals/translation-ui-proposal.md](docs/internals/translation-ui-proposal.md).
- **content-blocks-media**: namespace `ContentBlocks\Media\` (the core's seam is `ContentBlocks\Storage\MediaLibraryInterface`, out of that namespace on purpose). A `cb_media` row per stored file (`path` unique in its stored spelling, kind, title, alt, MIME, size, dimensions) + `cb_media_folder`. **The stored value stays a path**: nothing downstream knows a library id. Rows are written **through DBAL** (`MediaRows`), never `flush()`: the importer stores files mid-transaction. The host's `FileStorageInterface` is decorated by a **factory** (`RecordingFileStorage::decorate()`) that keeps `AssetInventoryInterface` when the inner storage has it — the GC tests `instanceof`, a plain decorator would switch it off. A failed row is **logged, never thrown** (the file is stored already). `LibraryAssetReferenceProvider` makes every library file referenced for the GC; removing from the library deletes the row, never the file. `content-blocks-media:import` takes in pre-existing files, **used ones only by default** (`--all`, `--dry-run`), skipping the library's own provider. Config `content_blocks_media.kinds`. **The picker** is a shell fragment (`MediaShellExtension` → `@ContentBlocksMedia/picker.html.twig`, `assets/picker.js` + `picker.css` served by `content_blocks_media_asset`, no Stimulus): it claims `cb:media:browse` for its kinds, lists `GET /list` (canEdit on the area, newest first, search across folders, thumbnails through `ImageUrlResolverInterface` at 320), uploads through the **core's** `content_blocks_upload` then `POST /place` files it in the current folder. **Self-contained**: URLs, area and CSRF token (`content_blocks`) on the `<dialog>`, CSS falls back on every token — so the workbench can render it. It **stops the propagation of every keydown** (the builder's document handler would close the Navigator on Escape and paste on Ctrl-V) and turns Enter in search into a search (it would submit `method=dialog`). Routes: default `/_content-blocks/media`, `config/routes/bare.php`; the sandbox mounts them under `/admin/media`. Sandbox: `App\Media\E2eMediaLibrary` **decorates** the package's library and forces kinds from the `cb_e2e_media` cookie (`none` for none), pinned by `media-library-browse.spec.js`; the picker by `media-library-picker.spec.js`. Own Vitest (`assets/test/picker.test.js`). **Managing** (`ManageController`: folders, title/alt, move, remove, usage; ids in the JSON body) needs `MediaManagerInterface::canManage()`, **denied by default** (`AllowAllMediaManager`; the sandbox aliases it); `place` is open to an editor only for a root file uploaded in the last hour. **Usage** (`MediaUsage`): `LIKE` on the file *name* over block draft/published data (relative TinyMCE spellings, escaped slashes; `CAST AS TEXT` on PostgreSQL), confirmed by `AssetReferenceCollector`; only blocks are listed; pages the editor cannot edit are counted, not named. Pinned by `media-library-manage.spec.js`. **Workbench**: the picker fragment is `standalone: true` (core `BuilderShellFragment::$standalone`, a fragment that reads nothing off `.cb-shell`), so the i18n workbench renders it (`cb_shell_fragments(area)` filtered on `fragment.standalone ?? false`) and media rows get *Pick from the library* (`data-act="browse"`, `WorkbenchPageController` `mediaKinds`, gated on `interface_exists`). The library's alt is **never** copied into a translation (it is in one language). Pinned in `translation-workbench.spec.js`. **File-browser behaviour**: selection = set of ids + anchor (click / click-again to let go / click on empty / Ctrl-Cmd toggle / Shift range / Ctrl-A; Escape clears the selection before closing); desktop files (`Files`) dropped on the main zone upload one by one into the shown folder; picker files (`application/x-cb-media`) dragged onto a folder or trail crumb move via `file/move` with `ids` (all-or-nothing, also `file/remove`); *Insert* needs exactly one file. **Actions menu**: `MediaActionProvider` (key `content-blocks-media.library`) opens the picker in library mode (`kind=all`, no Insert); the core shell now calls `cb_builder_actions(area, topbarActions)` itself, so providers' actions show on a direct launcher include too (deduped by key). **Escape** goes through the dialog's `cancel` event (clears the selection first), never a keydown close, which let Chrome close the builder behind it. **Scroll loading**: a sentinel after the grid, `IntersectionObserver` rooted on the scrolling zone (300px look-ahead), one next page at a time, a next page reuses the listing's generation and never supersedes it, the observer is re-observed after each listing (its last word is stale), new tiles are appended, not repainted. Rationale: [docs/internals/media.md](docs/internals/media.md).
- **content-blocks-seo**: an **SEO audit** panel (shell fragment + Actions menu entry `content-blocks-seo.audit`, `SeoActionProvider`), no table, no route but its assets (`content_blocks_seo_asset`, `/_content-blocks/seo` by default, `routes/bare.php` to move it; the sandbox mounts it under `/admin/seo`). A pure JS linter (`assets/audit.js`, Vitest) runs in the editor's browser on the preview URL fetched with `cb_chrome=0`: headings over the **whole page** (the host's `h1` counts; a skipped level only when the skipping heading is in the area), images/links/paragraphs **inside the area only**. A finding inside `[data-cb-block-id]` is a button dispatching the core's inbound `cb:focus`. Re-audits (debounced) on `cb:ready` / `cb:block:saved` / `cb:section:saved` / `cb:area:changed` while open. Config `content_blocks_seo.{paragraph_max_words, generic_link_texts, disabled_checks}`; `SeoChecks::ALL` is held equal to `CHECKS` in `audit.js` by a test. Second layer (target keyword from a host provider) still on the roadmap. Rationale: [docs/internals/seo.md](docs/internals/seo.md).
- **content-blocks-kit** : dépend de content-blocks. Fournit ~19 blocs prêts à l'emploi, **autonomes** (aucune dépendance Tailwind/Bootstrap/LiipImagine/icônes ; markup neutre `cb-kit-*` stylé par une feuille `kit.css` servie à la route publique `content_blocks_kit_asset_css`, linked with its content hash by `cb_kit_stylesheet_url()`) : title (taille visuelle découplée du tag sémantique + couleur palette), text (+ couleur palette), rich_text, image (with resize/fit/ratio/caption/rounded corners per corner and per viewport (`CornerRadius`, an older single set of corners read as desktop), a fixed height per viewport through `--cb-kit-img-h(-t|-m)`, on `custom` and on `full`, which fills the column: a banner), gallery (grille/carrousel), button (`fullWidth` per viewport through `ResponsiveType`, core floor `^1.7.2`; all three → `cb-kit-btn--block`, else `--block-d/-t/-m`), button_group (1 à 3 boutons en ligne, taille/alignement partagés, stacking per viewport under the old key `stackOnMobile`, whose plain `true` means mobile only and keeps `--stack`, plus `--stack-d/-t`; `options.max_items`), card, list, icon (IconSet livré; opt-in `options.custom_svg`: an editor's SVG, `name: custom` + `customIcon`, rebuilt from a whitelist by `SvgIconNormalizer` as a luminance mask over `currentColor`, random mask id per render, headless `customIconSvg`; on in the main sandbox, pinned by `kit-icon-custom-svg.spec.js`; rationale: [docs/internals/kit.md#an-uploaded-icon-is-a-mask](docs/internals/kit.md#an-uploaded-icon-is-a-mask)), alert, divider, accordion (`<details>` natif), table, embed (`cb_embed_url` YouTube/Vimeo), video (self-hosted file in a native `<video>`, through the core's `VideoUploadType`; autoplay is always muted, controls are forced on without autoplay; uploads need `video/mp4`/`video/webm` added to `allowed_mime_types`; a YouTube/Vimeo URL pasted as the file is refused, pointing at embed), breadcrumb, html_raw (**désactivé par défaut** — rend `{{ html|raw }}`, opt-in via `enabled: true`), tabs. Les champs couleur (title/text/icon/divider + swatches TinyMCE) puisent tous dans la palette core `content_blocks.palette`.
  - **Config sémantique** (`config/packages/content_blocks_kit.yaml`) : `content_blocks_kit.blocks.<type>.{enabled, options, choices, defaults}` — `enabled:false` dé-enregistre le service (jamais dans le picker ; `html_raw` est off par défaut, cf. `ContentBlocksKitBundle::DEFAULT_DISABLED`) ; `options` = knobs bloc (ex. `gallery`/`card` `max_columns`) ; `choices` = allow-list qui restreint/réordonne un `ChoiceType` (fallback sur le set complet si vide/invalide) ; `defaults` = override des valeurs initiales. Base `AbstractKitBlock` : `choiceFields()` (source unique des maps, consommée par `choices()`/`choiceConstraint()` — contrainte = superset complet, restreindre le picker n'invalide jamais une donnée stockée), `defaults()` (mergé par le `getDefaultData()` final), `describe()` (introspection). Gating + merge dans `resolveBlocks()` (pur, testable). Commande `content-blocks-kit:blocks [type]` documente toute la surface (lit `describe()`, jamais périmée).
  - Les champs couleur des blocs réutilisent le `PaletteColorType` du core ; le `color_map` TinyMCE lit la palette via `cb_color_palette()`.
  - **CI/tests** : le kit a son propre PHPUnit + Vitest, et un path repository vers le core local (composer.json) — il teste toujours le core courant du monorepo, pas la dernière release Packagist.

### Installation locale
Les packages sont liés en symlink via les repositories `path` de Composer.
Pas besoin de Packagist pour le développement local.

## Modèle de Données

```
ContentArea → Section → Column → Block
```

`ContentArea` est un conteneur sans titre ni slug — c'est à l'application hôte de fournir sa propre entité (ex: `Page`) avec une relation vers `ContentArea`.

### Entités

| Entité        | Table              | Champs clés                              |
|---------------|--------------------|------------------------------------------|
| `ContentArea` | `cb_content_area`  | id, published_at, published_revision (set by Publish only: the host's cache key, [docs/guide/caching.md](docs/guide/caching.md)) |
| `Section`     | `cb_section`       | id, content_area_id, layout, position    |
| `Column`      | `cb_column`        | id, section_id, preset, position         |
| `Block`       | `cb_block`         | id, column_id, type, data, position      |

- **Section.layout**: `full`, `two_cols`, `three_cols` plus the host's own layouts (`content_blocks.section.layouts`, resolved by `SectionLayoutRegistry`)
- **Column.preset**: `col-N`, a span on a 12-unit grid (`col-12`, `col-6`, `col-3`…), rendered as `flex-grow: N`. It is the **draft** value; `published_preset` is what the public page renders
- **Section background image** (Style group, `stylingCustom` on): `styling.backgroundImage` + `backgroundSize`/`backgroundPosition`/`overlayColor`/`overlayOpacity`, rendered by `StylingSectionDecorator` as `cb-section--bg-image` and `--cb-s-bg-img` (URL through `ImageUrlResolverInterface` at 1920, escaped for `url("…")`); a veil ≥ 40% decides the tone class
- **Preset/initial settings accept host keys** (`ignoreExtraKeys(false)` on the settings and styling nodes); a near-miss of a core key (Levenshtein ≤ 2) is refused as a typo
- **`ResponsiveType`** (`ContentBlocks\Form\Type`): any `entry_type` once per viewport under the D/T/M switcher, stored `{desktop, tablet, mobile}`; `inherit` (default) = blank takes the viewport above, *Same as above* on a choice below desktop, a checkbox below desktop becomes a three-way select; a plain stored value opens as the desktop's (no migration). Read with `Responsive::resolve($value, $normalize, $default)`, rendered with Twig `cb_responsive_vars()` / `cb_responsive_classes()` (one variable / class per range, inheritance resolved). `SliderPerViewType` and `ResponsiveLengthType` build on it; the flat-sibling settings (`textAlignTablet`, `displayTablet`, the kit image's `customHeightTablet`) do not, their storage would change. Guide: [docs/guide/responsive-settings.md](docs/guide/responsive-settings.md)
- **Settings per viewport**: `columnsPerRow` (`{desktop,tablet,mobile}`, a plain int = desktop; a blank viewport keeps its presets, no inheritance; `cb-section--cols-*`), `sliderPeekSize` (`--cb-slide-peek-size`), block `styling.textAlignTablet|Mobile`, and visibility (`ViewportVisibility`: section `hiddenOn`, block `_hiddenOn`, the one reserved key with a form field; `cb-hide-d|t|m`, dimmed under the chrome, ignored on a tab section). A host field on `StylingType` renders on sections and blocks through one `StylingDecoratorInterface` (`ContentBlocks\Styling`). Pinned by `viewport-settings.spec.js`. Rationale: [docs/internals/rendering.md#visibility-per-viewport](docs/internals/rendering.md#visibility-per-viewport)
- **Section settings for layout**: `reverseOnMobile` (only where mobile resolves to a grid, `cb-section--reverse-mobile`: stacked columns read last to first at ≤540px). A block's styling has `textAlign` (class `cb-block--text-*`), `maxWidth` and `alignSelf`. A background colour adds `cb-section--bg-dark|light` / `cb-block--bg-dark|light`, from `ContentBlocks\Palette\ColorTone` (also Twig `cb_color_tone()` / `cb_color_is_dark()`), the rule the library thumbnails use
- **Column.settings** (`draft_settings`/`published_settings`): the column's `label`, the tab title. Sanitized by `ColumnSettings::sanitize()` wherever it arrives (clipboard, template, import)
- **Column styling** (`Column.settings.styling`: padding, background colour/image + veil, `borderRadius` per corner and per viewport (`ResponsiveBoxSpacingType` `corners: true`, `{desktop|tablet|mobile: {top,right,bottom,left}}` in `border-radius` order like the kit image, one `--cb-c-radius(-t|-m)` shorthand each), `verticalAlign`), edited in the section sidebar's **Columns style** tab (`ColumnStylesType`, children `c{id}`; split out by `SectionSidebarController`, journalled with `JournalScope::sectionAndColumns()`). `StylingColumnDecorator` puts `--cb-c-*` + `cb-col--styled` on `.cb-col`, and only then the column renders a `.cb-col__inner` (padding on `.cb-col` would widen it): an unstyled column keeps its bytes. Background image through the shared `BackgroundImage` (width `max(800, span×160)`). Covered by the asset GC, export/import, the headless `columns[].styling` and the AI schema (`$defs.columnStyling`, from the same `ColumnStylesType::STYLING_OPTIONS` + `keepColumnFields()`, which drops host `StylingType` extensions a column would lose); select blocks with `.cb-col .cb-block`, never `>`. Rationale: [docs/internals/rendering.md#column-styling](docs/internals/rendering.md#column-styling).

### Columns and tabs

The section sidebar's **Columns** group adds, names and removes columns (`ColumnsController`: `POST /section/{id}/columns`, `POST /column/{id}/delete`, `POST /column/{id}/settings`; CSRF + canEdit, journalled). Adding or removing re-spans the live columns to equal (undo restores them); the last live column cannot go; at most `MAX_COLUMNS` = 20. The `display` section setting (`SectionDisplay`: `grid` | `tabs` | `accordion`, also a layout option) shows the columns as **CSS-only tabs**: one radio per column, then `.cb-tabs__nav` labels, then `.cb-row`, as siblings so `:checked ~` reaches both (rules written out to 20 in `layout.css`), or as a **CSS-only accordion**: a checkbox and a `.cb-accordion__header` label before each column *inside* `.cb-row` (`:checked + label + .cb-col`, no per-index rule, panels independent; the row turns `display: block`). `accordionSingle` swaps the checkboxes for radios plus a hidden `.cb-accordion__none` radio and a twin `--close` header per panel (a radio cannot be unchecked); `accordionCollapsed` opens nothing. Twig's `0 == null` is true: compare the open index with `is same as`. Anything walking columns must select `[data-cb-column-id]`, never the row's children by position. In the builder the overlay keeps the open tab/panels across reloads (`sessionStorage`, a list of column ids), opens a block's tab or panel when it is focused, and `patchSection` swaps the radios and nav (or re-inserts each toggle + header before its column) in place. Rationale: [docs/internals/rendering.md#columns-and-tabs](docs/internals/rendering.md#columns-and-tabs).

**Display per viewport and slider.** `display` is the desktop value; `displayTablet` / `displayMobile` inherit and can only get more compact (`SectionDisplay::resolve()`: grid|slider → grid|slider|accordion, tabs → tabs|accordion, accordion stays), clamped server-side and in the sidebar. A uniform section keeps `cb-section--display-*` byte for byte; one that changes adds `cb-section--responsive cb-section--t-* cb-section--m-*`, and `layout.css` scopes slider rules to disjoint ranges and accordion rules downwards. Tabs → accordion reuse the tab radios (headers are `<label for>` inside the row). The **slider** is `scroll-snap` (a column per slide, `--cb-slides-d/t/m`); `assets/slider.js` (public route `content_blocks_asset_slider`, linked only when a section needs it, always in the builder) adds arrows, dots, autoplay and ARIA, and reads from CSS whether a section is a slider at the current width. **A block's carousel** runs on the same script: any `[data-cb-slider]` container whose direct child is `.cb-slider__track` (each child a slide); `SliderOptionsType` (enabled / perView / peek per viewport, controls, autoplay, loop), Twig `cb_slider(options)` → `{class, style, config}`, and `BlockAssets::SLIDER` (`content-blocks:slider`, resolved by `BlockAssetUrls` to the versioned route) links it; the script keeps a `Set` of hosts so a block replaced by a hot reload is destroyed. Sandbox `App\ContentBlocks\Block\CarouselBlock`, pinned by `block-slider.spec.js`. **Continuous scrolling** (`sliderContinuous`/`sliderSpeed`, block `continuous`/`speed`, px/s, replaces autoplay): `continuous` is in the config only when on; snapping is turned off on the slides (inline), never on the row, whose `scroll-snap-type` is how the script knows it is a slider; a hand/arrow/dot holds it 1.5 s, hover ×0.25, keyboard focus stops it, rewinds at the end (no clones), hover share `hoverSpeed` (0 stops), `direction`. **In the sidebars** the options fold into *Slides* / *Navigation* / *Motion* (`SliderFields::GROUPS` → `cb_fold`); `content_blocks.slider.hidden_options` (+ the `hidden_options` option of `SliderOptionsType`) removes fields, stored values kept. Rationale: [docs/internals/forms.md#slider-options-in-groups](docs/internals/forms.md#slider-options-in-groups). **Other options** (pause button unless `hidePause`, `step` slide|page, `indicator` dots|counter|progress, `drag` mouse only and never in the builder, `center` with the glimpse, block `gap` per viewport): one reader `ContentBlocks\Slider\SliderConfig::build()`, an option at its default stays out of `data-cb-slider` (and the `pause`/`play`/`counter` labels travel only when used) so existing sliders keep their bytes; pinned by `slider-options.spec.js`. Pinned by `slider-continuous.spec.js`; rationale: [docs/internals/rendering.md#continuous-scrolling](docs/internals/rendering.md#continuous-scrolling). Guide: [docs/guide/custom-blocks.md#a-carousel-inside-a-block](docs/guide/custom-blocks.md#a-carousel-inside-a-block). **Order per viewport**: dragging in the preview on tablet/mobile posts the visual sequence to `ViewportOrderController` (`POST /area/{id}/viewport-order`, `/reset`), ranks stored under `_order` in section settings / block data, rendered by `ViewportOrder` as `--cb-order-t/m` (an unranked sibling follows its desktop predecessor), journalled as the `order` field. The overlay reads the viewport through `matchMedia`, not the topbar button. The section label (`.cb-section-handle`) drags the section past 4px. Rationale: [docs/internals/rendering.md#display-per-viewport](docs/internals/rendering.md#display-per-viewport).

**Anchors, links to a tab, peek, gutter.** `anchor` (section setting, *Advanced* panel) is the section's `id`: `SectionAnchor` cleans it (pasted `#` dropped, spaces → dashes) and the form refuses a non-id in a POST_SUBMIT listener (a bare form factory has no validator, so no `constraints`); the decorator and the headless tree re-check it, and the **area render** keeps the first of two equal ids (a duplicate keeps its anchor). `patchSection` copies the `id`. `assets/panels.js` (public route `content_blocks_asset_panels`, linked by a public page with tabs or an accordion, never in the builder) opens `#anchor-N` (from 1), a panel's own id or anything inside a closed panel, on load and `hashchange`. A click on a tab of an anchored section writes `#anchor(-N)` back with `history.replaceState` (no entry, no scroll); the section sidebar shows the page link (`data-cb-public-url` on the shell + `#anchor`) with a *Copy link* button. `sliderPeek` → `cb-section--slider-peek`, `--cb-slide-peek-w` subtracted by every slide-width rule with a `0px` fallback. `content_blocks.section.gutter` (null by default, `SectionGutter` refuses what could end the rule) → `cb-content-area--gutter` + `--cb-gutter-default`, the host's `--cb-section-gutter` wins; a styled section takes it as its left/right padding fallback. The near-miss check skips a key extending a core key (`anchorId`). Rationale: [docs/internals/rendering.md#section-anchors](docs/internals/rendering.md#section-anchors).

**Sections as tabs.** A section with `tab: true` (sidebar **Tab** panel, or the toolbar's *Turn into tabs*, `POST /section/{id}/tabs`, which adds a second tab, journalled as one step) joins the consecutive `tab` sections into one group (`SectionTabs::group()`, shared by the HTML render, the headless tree's `tab`/`tabGroup` and the navigator; `tabNewGroup` splits a run, a deleted section never starts one, ≤ `MAX_TABS` = 20). The group's look is the first tab's `tabStyle`, a `TabStyle` (`underline`/`pills`/`cards`, config `content_blocks.section.tab_styles`, `TabStyleProviderInterface`, its `fields` gate subtitle/icon in the sidebar via `SectionSettingsType::tabStyleCondition()`, its `template` draws one tab; the icon is `aria-hidden`). On a phone the group is an accordion, so a tab that shows its own columns as tabs/accordion stacks them under `.cb-col-title` (`SectionDisplay::IN_TAB_GROUP_MOBILE`, sidebar clamps too). A copy (duplicate, paste, template) drops `tabNewGroup` (`SectionTabs::joinNeighbours()`) to join where it lands. In the builder the tab bar selects a section and `patchSection` relabels it in place, reloading only when the effective style or a cleared title changes it. Seams `SectionSettingsResolverInterface` / `SectionCloneObserverInterface` (i18n translates the title/subtitle). Pinned by `section-tabs.spec.js` and both immutability nets. Guide: [docs/guide/section-tabs.md](docs/guide/section-tabs.md); rationale: [docs/internals/rendering.md#section-tabs](docs/internals/rendering.md#section-tabs).
- **Block.type** : identifiant du BlockType (ex: `text`, `title`, `image`)
- **Block.data** : JSON libre, structure dépend du type de bloc

### Draft / publié — le rendu public est immuable

**Aucune action du builder ne change la page publiée.** Le mode PUBLIC ne lit que
l'état publié : une Section/Column n'est sur la page qu'une fois `published_at`
posé, un Block qu'une fois `published_data` écrit, chacun à sa `position`
publiée, dans sa colonne publiée, avec ses settings publiés. Chaque champ
mutable a son jumeau draft — `position`/`previewPosition`,
`publishedData`/`draftData`, `publishedSettings`/`draftSettings` — et la règle
tient tant que **rien n'écrit un champ publié hors de `publish()`**.

Deux pièges que ça a coûté (RC3, remontés d'un site en prod) :
- **`deleted` est un drapeau draft**, pas une suppression. Le rendu public
  l'ignore : supprimer un bloc n'enlève rien de la page en ligne avant Publish.
  Le rendu public ne pose jamais le drapeau non plus (les templates élaguent un
  sous-arbre marqué dès que `chrome` est faux — ce qui est juste pour la preview
  `cb_chrome=0`, et serait la fuite en public).
- **La FK `Block.column` est la position draft** : un glisser-déposer entre
  colonnes l'écrit tout de suite, parce que c'est elle que le builder, la preview
  et les cascades Doctrine parcourent. `published_column_id` retient la colonne
  publiée ; `Block::moveTo()` la pose, `restoreTo()` (appelé par le publisher au
  Discard) la reprend. Les deux synchronisent les deux côtés de l'association —
  Doctrine annule l'orphan removal quand l'entité rejoint une autre collection,
  donc l'ordre `removeElement` puis `add` est ce qui garde le bloc vivant.

Filet : `tests/Rendering/PublishedRenderImmutabilityTest.php` (chaque contrôleur
du builder contre un rendu public snapshoté) et
`assets/test/e2e/published-render-immutability.spec.js` (le vrai builder, la
vraie page publique, comparaison octet pour octet). Toute nouvelle action de
builder s'y ajoute.

## Système de Blocs

### Principe
1. Chaque type de bloc implémente `BlockTypeInterface`
2. Il est annoté avec `#[AsContentBlock]`
3. Le `BlockTypeCompilerPass` auto-tag les services via l'attribut
4. Le `BlockTypeRegistry` centralise tous les types disponibles

### Créer un bloc custom
```php
use ContentBlocks\BlockType\AsContentBlock;
use ContentBlocks\BlockType\BlockTypeInterface;

#[AsContentBlock]
final class MyBlock implements BlockTypeInterface
{
    public function getType(): string { return 'my_block'; }
    public function getLabel(): string { return 'Mon Bloc'; }
    public function buildForm(FormBuilderInterface $builder, array $data): void {
        $builder->add('content', TextType::class, ['data' => $data['content'] ?? '']);
    }
    public function getDefaultData(): array { return ['content' => '']; }
}
```

Le bloc sera automatiquement détecté et enregistré dans le `BlockTypeRegistry` grâce à l'autoconfiguration Symfony.

**CSS/JS per block**: a type implementing the optional `BlockAssetsInterface` returns a `BlockAssets` (stylesheets, modules, classic scripts, Encore `entries`) from `assets(array $data)`, the data the view receives. `BlockRenderer` collects them for the blocks rendered, `BlockAssetUrls` dedupes them, resolves paths through `assets.packages` when present and `entries` through `EntrypointResolverInterface` (Encore adapter `EncoreEntrypointResolver`, registered only if WebpackEncoreBundle is installed; a host aliases its own for Vite), and `content_area.html.twig` links each once. In PREVIEW each wrapper carries `data-cb-assets`, and the overlay's `ensureAssets()` links what a hot-inserted block brings. Sandbox demos: `App\ContentBlocks\Block\CounterBlock` in the main sandbox (AssetMapper: its module is an `entrypoint: true` in `importmap.php` passed to no `importmap()` call, so the public page's `importmap('front')` maps its relative import while it runs only where a counter renders) and in the Encore one (an Encore entry), pinned by `e2e/block-assets.spec.js` and `e2e-encore/block-assets.spec.js`. Gotchas, measured: an Encore entry's file alone never runs (no runtime), and an AssetMapper relative import 404s unless its module is declared an importmap entrypoint (passing it to `importmap()` would run it everywhere). Rationale: [docs/internals/rendering.md#css-and-js-a-block-declares](docs/internals/rendering.md#css-and-js-a-block-declares).

**Headless rendering**: `ContentAreaNormalizerInterface` (`ContentBlocks\Headless`) renders an area as a tree of arrays (`format: 1`, `toJson()` for HTTP; Twig `cb_content_area_data()` / `cb_content_area_json()`), from the same `RenderTree` (`@internal`) as `BlockRenderer`, so the public JSON follows the same published/draft rules and is snapshotted by both immutability tests. No package route: the host decides which pages are public (sandbox: `App\Controller\HeadlessController`, `/api/page/{id}`). A missing mode goes through `resolveMode()`, including for `normalizeBlock()`/`normalizeSection()` (no PREVIEW default, unlike the fragment renders). `BlockJsonNormalizerInterface` (autoconfigured pipeline) does what a view does for a client with no Twig; the kit's `KitJsonNormalizer` sanitizes rich text, checks links and resolves images, and i18n warms translations through `PrefetchingContentAreaNormalizer`. The i18n one is registered behind `interface_exists()` until its core floor reaches `^1.6`. Rationale: [docs/internals/rendering.md#the-data-render](docs/internals/rendering.md#the-data-render).

**Render cache** (`content_blocks.render_cache`, off by default): `CachingBlockRenderer` (`@internal`) decorates `BlockRendererInterface` outermost (-1024) and stores `render()` in PUBLIC per published revision + locale + scheme/host/base path + host `RenderCacheKeyPartInterface` parts + a token drawn per container build; a tag-aware pool is freed on `AfterContentAreaPublishEvent` (`RenderCacheInvalidator`, tag `cb_area_{id}`). A block type implementing `UncachedBlockInterface` is cut out (`RenderContext::withUncachedMarkers()` → `<!--cb-uncached:ID-->` in `block.html.twig`) and redrawn on each hit by `BlockRenderer::renderBlockView()`, one fetch-join for all; nothing is stored when markers are missing (a host renderer). **Dependency tags**: `RenderCacheTags` (public, registered even with the cache off, a no-op then) — `add()` from a resolver/decorator or Twig `cb_cache_tag()` tags the render being stored (a stack of frames: a nested area tags the outer page too), `invalidate()` for the host, `area($area)` = `cb_area_{id}`, which Publish already invalidates (a carousel of pages needs no listener); a hit runs no resolver, so a side-effecting one (JSON-LD) is skipped, said in the guide. It sees Publish only: a write to published fields elsewhere waits for the next one. Sandbox: on for the Playwright suite only (`CB_RENDER_CACHE=1`, pool `cache.content_blocks` emptied by `bin/reset.sh`), `App\ContentBlocks\Block\VisitorBlock` (uncached, cookie `cb_e2e_visitor`), `App\ContentBlocks\Cache\SandboxRenderCacheKey` (instance + cookie `cb_e2e_cache`, which the immutability spec sets so it compares real renders), `App\ContentBlocks\Block\PageTeaserBlock` + `PageTeaserResolver` (tags another page's area; view tag `sandbox_teasers`, invalidated by `/test-fixtures/render-cache/invalidate/{tag}`), pinned by `render-cache.spec.js`. Guide: [docs/guide/caching.md](docs/guide/caching.md); rationale: [docs/internals/rendering.md#the-render-cache](docs/internals/rendering.md#the-render-cache).

**Blocks that read other blocks**: a type implementing the optional `PreviewDependentInterface` (`dependsOn(Block $block, Block $changed): bool`, by type or by the block a field targets) is re-rendered in place when what it reads is saved, added, duplicated, moved or deleted (sections too): `PreviewDependents` (`@internal`) renders the live dependents into the same response (`dependents: [{id, html}]`, in `cb:block:preview` for a save; `dependentsReload: true` when one opts out of hot reload or throws), and the builder posts `cb:block:replace` with `dependent: true` (a miss is silent). Nothing is walked unless a registered type implements it. Its view reads neighbours through `AreaBlocksInterface` (blocks a mode renders in page order + the data that mode reads; draft deletes left out of PREVIEW). Sandbox: `App\ContentBlocks\Block\CounterTotalBlock` + `CounterTotalResolver`, pinned by `preview-dependents.spec.js`. Guide: [docs/guide/custom-blocks.md#blocks-that-read-other-blocks](docs/guide/custom-blocks.md#blocks-that-read-other-blocks); rationale: [docs/internals/frontend.md#blocks-that-read-other-blocks](docs/internals/frontend.md#blocks-that-read-other-blocks).

**Picker categories**: `#[AsContentBlock(category: 'media')]` puts a block in a picker group (`priority` orders it inside); built-ins `text`, `media`, `layout`, `actions`, `advanced`, and `other` for a block without one. `BlockCategoryRegistry` merges `content_blocks.picker.categories` and applies `picker.blocks` (type → category, wins over the attribute); `BlockRenderer` sorts the tiles by group (stable) and emits `#cb-block-categories` beside `#cb-block-types`; the overlay draws headings only when two groups or more are non-empty, so a host without categories keeps its flat grid. Undeclared category → refused at compile time by `BlockTypeCompilerPass`. Guide: [docs/guide/custom-blocks.md#picker-categories](docs/guide/custom-blocks.md#picker-categories).

### Vignettes de la bibliothèque de sections

Les cartes de la bibliothèque portent une vignette dessinée à la volée depuis le payload du snapshot (`SectionPosterBuilder`) : presets de colonnes réels, une tuile par bloc, avec la vraie image (`<img>` vers le fichier stocké) et le vrai texte. **Ce n'est pas une capture** — donc pas de colonne, pas de migration, pas de stockage, pas de navigateur headless, et les modèles enregistrés avant la fonctionnalité en ont une aussi. Le spec JSON est exposé par `list()` sous la clé `poster` et rendu en DOM par `cb-builder#_buildTemplatePoster`.

La vignette porte aussi la **couleur de fond** de la section (y compris celle héritée de son preset `styleName`, résolue avec la même précédence que `BlockRenderer::applyPresetSettings`) et celle de chaque bloc — le sous-arbre `styling` est schéma core, donc lu directement, sans passer par un hint. Le texte est repeint selon la luminance du fond, à l'échelle de la section et de chaque tuile. Padding/marges/min-height sont volontairement ignorés (bruit à cette taille).

Le core ignore la forme de `block.data` : un type de bloc déclare ce qu'il vaut la peine de montrer via l'interface **optionnelle** `BlockPreviewHintInterface` (`previewHint(array $data): ?BlockPreviewHint`), avec six formes — `image`, `heading`, `text`, `button`, `rule`, `generic`. Ne pas l'implémenter reste correct : la tuile affiche alors le label du type. Le `$data` reçu est brut, d'âge inconnu et non résolu (aucun `BlockDataResolverInterface` n'est passé) — lire défensivement. Le kit l'implémente sur 14 blocs ; `icon`, `table` et `html_raw` restent volontairement des tuiles nommées.

## UI Admin

### Live Components (CRUD serveur)
- **BlockComponent** (`ContentBlocks:Block`) : **le seul qui reste**. Édite un bloc dans la sidebar, soumet son form, écrit le draft. Marqué `@internal` — il est piloté par les templates du builder, ce n'est pas un point d'extension hôte.

Les composants `ContentAreaBuilder`, `Column` et `Section` n'existent plus : tout le CRUD structurel (sections, colonnes, réordonnancement) est passé aux controllers AJAX sous `/_content-blocks/*`, pilotés côté client par `cb-builder`. La règle d'architecture ci-dessous vaut toujours pour ce qui reste et pour les blocs custom, mais le builder lui-même n'a plus qu'un Live Component.

### Stimulus Controllers (contrôle DOM)
Les 14 controllers livrés (source unique : `assets/package.json`) :
- `cb-builder-launcher` : ouvre le `<dialog>` du builder depuis le widget hôte
- `cb-builder` : orchestration de la fenêtre builder (sidebar, postMessage iframe, sauvegarde). The controller keeps its lifecycle and the `_onMessage` table; each feature is a file in `assets/builder/` (a class never instantiated, copied onto the controller by `mix()`, which throws on a name defined twice), so `this` is still the controller and the Vitest spies on `controller._x` still hold. A new feature is a new file plus one line in the `mix()` call. Rationale: [docs/internals/frontend.md#the-builder-controller-is-split-by-feature](docs/internals/frontend.md#the-builder-controller-is-split-by-feature). Porte aussi le **contrat d'événements `cb:*`** : nine are public (detail shapes in docs/guide/host-services.md#builder-events) — five outbound (`cb:ready`, re-emitted as a DOM event from the iframe's postMessage, `cb:block:saved`, `cb:section:saved`, `cb:builder:action`, and `cb:block:rendered` inside the iframe) et trois **entrants** qu'un fragment de shell ou l'hôte dispatche vers le builder : `cb:area:changed` après avoir modifié la zone côté serveur (le builder recharge la preview et resynchronise Publier/Annuler), et `cb:notify` (`detail.message` + `link: {label, href}` optionnel, ouvert dans un nouvel onglet) pour parler dans le snackbar du builder — la page hôte est sous la modale, hors de vue — et `cb:focus` (`{kind: block|section, id}`) pour sélectionner un élément comme un clic dessus — plus `cb:media:browse`, émis par le widget d'upload (voir `cb-file-upload`) — les 35 autres sont de la chorégraphie interne (including `cb:block:preview` / `cb:section:preview`, the preview markup shipped by the save itself: docs/internals/frontend.md#the-save-carries-the-preview-markup)
- **Fragments de shell** (`BuilderShellExtensionInterface`, autoconfiguré, fonction Twig `cb_shell_fragments(area)`; the Actions menu likewise calls `cb_builder_actions(area, topbarActions)` so `BuilderActionProviderInterface` entries show on a direct launcher include) : la moitié UI de `BuilderActionProviderInterface`. Un bundle rend ses propres templates **dans** `.cb-shell` (après le chrome, contexte isolé + `area`), donc son `<dialog>` et un `<script type="module">` servi par sa propre route — sans controller Stimulus, sans `controllers.json`, sans recompilation. Le shell appelle la fonction lui-même, donc un fragment apparaît aussi quand l'hôte inclut `launcher.html.twig` directement. Précédent : `DemoShellExtension` dans la sandbox, `assets/test/e2e/shell-fragments.spec.js`
- `cb-autosave` : sauvegarde debouncée des forms de sidebar
- `cb-section-settings-form` : sync live de la sidebar de settings de section
- `cb-block-styling-form` : idem pour le styling de bloc
- `cb-spacing-link` : lie les quatre côtés d'une grille de spacing
- `cb-viewport-tabs` : bascule desktop/tablet/mobile
- `cb-range` : slider avec valeur affichée
- `cb-tabs` : sidebar layout — tabs (`cb_group`), collapsible panels (`cb_panel`), the tab/panel last used per sidebar kind (`sessionStorage`), and the summary a closed panel shows (`data-cb-summary`)
- `cb-collection-sort` : réordonnancement des entrées de collection, and folding each entry to a header (first image + first text); the fold state is positional, kept by the controller and re-applied on `render:finished`, since Live re-renders by position
- `cb-condition` : affichage conditionnel générique de champs (`data-cb-condition="field:value1|value2"` sur une row ; checkbox → `true`/`false` ; `field` seul → non-vide). Plusieurs clauses se combinent en **ET** via `;` (ex. `size:custom;customHeightAuto:false`), chaque clause gardant son **OU** via `|`, and `||` separates whole alternative groups. Les instances s'imbriquent (scope = plus proche ancêtre) ; le controller est aussi posé sur la **racine du form d'édition de bloc** ([Block.html.twig]) pour qu'un `<select>` puisse gater des rows sœurs (resize image). Utilisé par le switch « Personnaliser le style » et `PaletteColorType` ; réutilisable dans les forms de blocs custom
- `cb-file-upload` : upload AJAX vers `content_blocks_upload` (`/_content-blocks/upload` par défaut, preview + status), utilisé par `ImageUploadType`. **Browse library**: shown only when a `MediaLibraryInterface` `supports()` the field's kind (`image`/`video`, read in `finishView()` so a video field asks for `video`); the button dispatches `cb:media:browse` (`kind`, `accept`, `value`, `pick({path, alt})`), claimed by `preventDefault()`, else the widget says no library answered. `pick()` goes through `_setValue`; `cb_alt_field` (kit: `image`, gallery items) names the sibling alt filled only when empty. The core ships no library: `klehm/content-blocks-media` or the host's. Sandbox: `App\Media\E2eMediaLibrary` (cookie `cb_e2e_media`), pinned by `media-library-browse.spec.js`. Guide: [docs/guide/media-library.md](docs/guide/media-library.md)
- `cb-tree` : le **navigateur** de la zone (voir plus bas)
- `cb-link` : the link field (`LinkType`): typing lists the host's pages (`GET /area/{id}/links`, canEdit), a pick stores a `cb-link:` reference shown as a chip (rendered server-side; the list is `data-live-ignore`); Enter and Escape stopped (autosave saves on Enter, the builder closes on Escape), options picked on `mousedown` so the input never blurs. Without a provider, a plain URL input

Ces controllers doivent être déclarés dans `assets/controllers.json` côté host — Flex l'écrit tout seul à l'install (mot-clé `symfony-ux` + `assets/package.json`), à la main sinon. Voir `packages/content-blocks/README.md`.

### Sidebar layout — tabs, panels, icon choices

Both sidebars are laid out from form options, never from a template: `cb_fold` (a group of neighbouring fields, one level under the panel, also without one and inside a compound field; `cb_fold_display`: `fold`, a `<details class="cb-panel--sub">` that is an ordinary `cb-tabs` fold, or `popover`, a link opening a native `<div popover>` that `cb-tabs` places under it; drawn by the `rows` macro, hidden by CSS while all its rows are; the kit's image *Dimensions* and video *Playback* are popovers, the slider options three folds; rationale: [docs/internals/forms.md#groups-inside-a-panel](docs/internals/forms.md#groups-inside-a-panel)), `cb_group` (tab; block = General / host tabs / Style, section = Structure / host tabs / Style — Structure's panels: Columns, Layout, Width, Advanced), `cb_panel` (a `<details>` panel; the panels of a group share a `name`, so the browser keeps one open — `cb_panels_exclusive: false` on the root form turns that off down the tree), `cb_help_tooltip` (long help behind an (i)), and on `ChoiceType` `cb_icons` + `cb_icon_layout` / `cb_icon_columns` / `cb_icon_labels` (icon buttons over the native radios/checkboxes, which cover their button so `.check()` works). Icons are names from `UiIconRegistry` (`CoreUiIcons`, 78; a host's `UiIconProviderInterface` is read first and can redraw one; Twig `cb_ui_icon()`). **The core's own fields get their layout in `finishView()`** (`SectionSettingsType`, `StylingType`: constant maps, `IconChoiceTypeExtension::decorate()`), never as options, so a bare form factory still builds them. The icon widget lives in `styling_widgets.html.twig`, not `cb_form_theme` (it calls `cb_ui_icon()`). **Rule: a field that gates another (cb-condition, JS sync) shares its panel, at worst its tab** — hence display + slider/accordion options + reverse on mobile + column widths all in Layout (`panels` macro `slots` for the hand-rendered rows). E2E reach a field with `reveal()` from `assets/test/e2e/helpers/sidebar.js`. Guide: [docs/guide/sidebar-fields.md](docs/guide/sidebar-fields.md); rationale: [docs/internals/forms.md#sidebar-tabs-and-panels](docs/internals/forms.md#sidebar-tabs-and-panels).

### Navigateur — la zone en arborescence

Le bouton **Navigateur** de la topbar (à gauche du sélecteur de viewport) ouvre l'arborescence : sections → colonnes → blocs, avec glisser-déposer, dupliquer et supprimer sur chaque section et chaque bloc. **Panneau flottant au-dessus de la preview**, pas un mode de sidebar : la sidebar reste l'endroit où l'on édite le nœud sélectionné, donc les deux servent ensemble (d'où : pas de backdrop, et Échap ne l'atteint qu'après toutes les vraies modales). **Il se déplace où l'on veut** — l'en-tête est la poignée (pointer events, donc souris/stylet/tactile), la position est bornée à la fenêtre du builder pour qu'il reste toujours attrapable, et re-bornée au redimensionnement. État ouvert/fermé et position sont retenus (`localStorage`).

**Le plan ne détient aucun état du contenu.** La sélection reste les marqueurs de la sidebar — le panneau surligne ce que la sidebar a d'ouvert, que le clic vienne de l'arbre ou de la preview, exactement comme le presse-papier lit sa sélection. Les mutations sont les endpoints qui existaient déjà (`move`, `duplicate`, `delete`) : le panneau signale, `cb-builder` exécute, donc tout passe encore par la file sérialisée unique. `GET /_content-blocks/area/{id}/tree` (`TreeController` + `AreaTreeBuilder`, canEdit) rend l'ordre draft, sous-arbres supprimés élagués ; `_applyDraftState()` est le point de passage qui prévient le panneau que la zone a bougé — aucun appelant ne peut l'oublier.

Une ligne de bloc, c'est **une icône plus une ligne de texte** : le texte vient de `BlockPreviewHintInterface` (le seam des vignettes de la bibliothèque) et retombe sur le label du type, l'icône est le `getIcon()` du type — le même glyphe que le picker d'ajout. Nommer le type *à côté* de ce label faisait doublon, un bloc sans rien à résumer lisant déjà son type comme label. **Les colonnes sont des nœuds en lecture seule** : dérivées du layout de la section, elles n'ont pas de CRUD propre. Le panneau vit à côté de `<main>` (c'est `.cb-shell` qu'il lui faut comme contexte de positionnement, pas une topbar de 56px), donc son bouton de topbar est hors de sa portée Stimulus : les deux se parlent par `cb:tree:toggle` / `cb:tree:state`. Détails : [docs/internals/frontend.md](docs/internals/frontend.md).

### Host additions to the UI

The topbar's **View page** link (`↗`, `cb_public_url(area)`) is on by default and hidden with `enable_public_link: false`. Hosts add markup without copying a template through empty Twig blocks: `cb_shell_topbar_left_end`, `cb_shell_topbar_right_start`, `cb_shell_topbar_right_end`, `cb_shell_end` in `builder/shell.html.twig`, and `cb_wb_head`, `cb_wb_topbar_left_end`, `cb_wb_topbar_right_start`, `cb_wb_topbar_right_end`, `cb_wb_end` in the workbench. Their names are frozen API (docs/guide/backward-compatibility.md). Bundles keep using shell fragments.

### ContentAreaType (FormType)
Un FormType Symfony prêt à l'emploi pour intégrer un ContentArea dans n'importe quel formulaire :
```php
$builder->add('contentArea', ContentAreaType::class);
```
Le type est rendu via un form theme (`@ContentBlocks/form/content_area_widget.html.twig`) auto-prepend par le bundle.

**Lifecycle (important)** : `ContentAreaType::buildView()` n'écrit **rien** en DB sur un GET. Si l'entité hôte n'a pas encore de `ContentArea` (création en cours ou donnée legacy), le widget rend un placeholder "save first" à la place du builder. Sur submit, `reverseTransform()` crée un `ContentArea` transient (persist sans flush) que le host commit via :
- `cascade: ['persist']` sur la relation côté entité hôte (recommandé), ou
- un `$em->flush()` explicite dans le controller du host.

Cette règle évite les rangées `cb_content_area` orphelines créées à chaque visite GET d'un formulaire de création.

### Templates
Les templates utilisent le namespace Twig `@ContentBlocks`.

## Configuration sémantique du bundle

Le bundle expose un arbre de config (`ContentBlocksBundle::configure()`), raccourci déclaratif des interfaces (qui restent la voie power-user et se cumulent avec la config) :

```yaml
# config/packages/content_blocks.yaml
content_blocks:
    content_version: 1                  # génération du schéma de contenu de l'hôte
    css_layer: ~                        # e.g. content-blocks: layout/styling/kit.css served in @layer, so host CSS wins; opt-in until 2.0
    section:
        default_width_mode: full        # 'full' | 'centered'
        default_max_width: 1320
        initial_settings: {}            # draft settings of a section added from the builder (preset-shaped, typed)
        layouts:                        # merged over full/two_cols/three_cols; `name: false` hides one
            four_cols: { label: '4 columns', columns: [3, 3, 3, 3] }   # spans add up to 12
    picker:                             # add-block picker groups (#[AsContentBlock(category: ...)])
        categories: { commerce: 'Shop' }  # merged over text/media/layout/actions/advanced/other; listed first
        blocks: { embed: commerce }       # move a block type to another group
    structure:                          # per area via BuilderStructureResolverInterface; endpoints refuse (409, reasons: [structure])
        sections: editable              # editable | fixed (no add/move/delete) | hidden (blocks only, implicit full section)
        columns: true                   # false: no Columns / Layout panels
    styling: true                       # false (or { block: false } / { section: false }) hides the free styling fields; presets stay, UI-only
    slider:
        hidden_options: [drag, continuous]  # slider options editors are not offered (sections and block carousels); UI-only
    palette:                            # couleurs nommées du PaletteColorType
        - { label: 'Primaire', color: '#eb0540' }
    section_styles:                             # presets de style de section
        - name: boxed
          label: 'Boxed'
          css_class: 'my-section--boxed'
          settings: { styling: { padding: { desktop: { top: 40, bottom: 40 } } } }
    upload:
        directory: null                 # non-null → active LocalFileStorage
        public_prefix: '/uploads/content-blocks'
        max_size: 10485760
        allowed_mime_types: [...]
```

**Versionnage de contenu** (`content_version`, int, défaut 1) : la forme de `block.data` est décidée par les types de blocs (hôte + kit), pas par le core — c'est donc l'hôte qui déclare sa génération de schéma et écrit ses migrations. Estampillé sur `cb_content_area.content_version` par `ContentAreaTouchListener` et sur `cb_section_template.content_version` à la sauvegarde d'un snapshot. **Le stamp d'une zone veut dire « dernière écriture sous la version N », pas « conforme à N »** : éditer un bloc ré-estampille toute la zone (index de ciblage, pas garantie) — migrer avant de laisser les éditeurs reprendre. `NULL` = antérieur au versionnage, jamais `0` (le node refuse `0`). Deux seams : `ContentVersionUpgraderInterface` (hôte, snapshots seulement — l'import ignore un numéro étranger) avec `DenyOnMismatchUpgrader` par défaut (refuse un écart connu, accepte `NULL`), et `EnvelopeUpgraderInterface`/`EnvelopeUpgradeChain` (core, structure du payload, chaîne vide aujourd'hui). Doc complète : [docs/guide/content-versioning.md](docs/guide/content-versioning.md).

Points clés du styling :
- **`PaletteColorType`** (`cb_palette_color`) : a row of swatches over native radios (None, the palette, « Personnalisé… » → free colorpicker; widget `cb_palette_swatches` in `cb_form_theme`), stocke un `#hex` simple (`''` = aucune), ou l'entrée de palette telle que déclarée — theme variables included: `var(--theme-primary, #eb0540)` renders as written, and its hex fallback (`CssColor::swatch()`) feeds the sidebar swatch, the tone classes, the thumbnails and TinyMCE; a stored non-hex value dropped from the palette stays on offer as its own choice. A back-office colour stores the bare `var(--brand)` and its provider passes the current hex as `PaletteColor::$swatch` (config key `swatch`); `ColorPaletteRegistry::swatch()`/`tone()` (entry swatch, else the `var()` fallback) is the one lookup, read once per request (`ResetInterface`). Sandbox: `App\ContentBlocks\Palette\BackOfficePaletteProvider`. Guide: [docs/guide/styling.md#theme-variables-in-the-palette](docs/guide/styling.md#theme-variables-in-the-palette). Remplace le `ColorType` dans `StylingType`. Interfaces : `ColorPaletteProviderInterface` (autoconfiguré) + `ColorPaletteRegistry`.
- **Défaut de fond transparent** : `CoreStylingDefaults` / `CoreBlockStylingDefaults` valent `''` (le hack `#ffffff` de l'époque `<input type=color>` est supprimé). Attention en upgrade : un `#ffffff` déjà persisté rend désormais un vrai fond blanc.
- **Presets de section avec settings** : `SectionStyle` porte `cssClass` **et** `settings` (même forme que `draft_settings`), mergés *sous* les settings de la section au rendu (`BlockRenderer::applyPresetSettings`) — les valeurs explicites de l'utilisateur gagnent clé par clé.
- **Switch « Personnaliser le style »** (`stylingCustom`) : les champs styling de la sidebar section sont cachés tant qu'il est off (progressive disclosure via `cb-condition`) ; off à la sauvegarde → le sous-arbre `styling` est purgé (le preset s'applique tel quel) ; on → champs préremplis depuis le preset. Les feuilles vides/false sont élaguées récursivement avant persistance (`SectionSidebarController::normalize`).

## Required host services

Two interfaces have no useful default and **must** be wired by the host:
- `ContentBlocks\Security\AccessCheckerInterface` — authorization (IDOR protection)
- `ContentBlocks\Preview\ContentAreaUrlResolverInterface` — maps a `ContentArea` to the public URL of its owner (for the iframe preview); the default `NullContentAreaUrlResolver` throws

## Optional host services

- `ContentBlocks\Replace\ContentAreaProviderInterface` — drives the "Insert content" picker (topbar). Default impl filters by id and labels rows as `#<id> — <updatedAt>`; override to search on title/slug and return meaningful labels via a join through the host's owning entity.
- `ContentBlocks\Image\ImageUrlResolverInterface` — seam entre le `src` stocké et l'URL rendue (`resolve(src, ?width, ?height): ResolvedImage{src, srcset?, sizes?}`). Défaut `PassthroughImageUrlResolver` : le source tel quel, aucun attribut en plus — le markup d'avant le seam, au byte près. Exposé aux templates par la fonction Twig `cb_image()` (`ContentBlocks\Twig\ImageExtension`, volontairement séparée de `ContentBlocksExtension` pour rester instanciable seule en test). Le kit y passe ses trois vues à images (`image`, `gallery`, `card`) : aliaser l'interface (CDN, LiipImagine) donne `srcset`/`sizes` partout sans override de template. `image` transmet la largeur d'affichage calculée (sm=400, md=800, lg=1200, ou custom) ; les vues fluides ne transmettent rien et laissent `sizes` au resolver — le template ne dérive un `sizes` que s'il a une largeur épinglée et que le resolver s'est tu.
- `ContentBlocks\Link\LinkProviderInterface` — link targets (autoconfigured, tag `content_blocks.link_provider`): `search()` feeds the link field's suggestions, `resolveMany()` turns stored references (`cb-link:{provider}:{id}[#fragment]`, a string, `LinkReference`) into URLs at render, **one batch per provider per page** (`LinkTokenResolver`, block data resolver at -256, after i18n; warms on the area's already-loaded blocks only; memo per request in `LinkResolver`, `ResetInterface`). Unresolved → `''`. `LinkType` (extends `UrlType`, so AI/schema/i18n read a URL) validates the token on save in a `POST_SUBMIT` listener; the kit's link fields use it through `LinkField` with `SafeLinkConstraint(references: true)`. Every render holding a reference is tagged `LinkCacheTags::for($provider, $id)` (`cb_link.{provider}.{id}`, resolved or not), which the host invalidates when the target moves: the one case where the public page changes without Publish. Core provider `AreaLinkProvider` is opt-in (`content_blocks.links.areas`). Sandbox: `App\ContentBlocks\Link\PageLinkProvider` (`/p/{slug}`) + `PageSlugCacheListener`, pinned by `link-references.spec.js`. In i18n a link is shared until a language points elsewhere (see the i18n bullet). In rich text, an `href` token is resolved the same way (`LinkTokens`, `@internal`, the one reader), an unresolved link unwrapped to its text; the kit's TinyMCE (`link_list`) and CKEditor (`LinkUI.registerLinksListProvider`, `cb-link` added to `link.allowedProtocols`, which replaces CKEditor's defaults) list the targets when the editor value `links` is `'1'`, fetched with `limit=50`; pinned by `e2e-encore/rich-text-ckeditor.spec.js` (Encore sandbox `PageLinkProvider`). Export carries each target's URL and label (`LinkTransferExtension`, `extensions."content-blocks/links"`); on import an id the site does not resolve becomes that URL. Guide: [docs/guide/links.md](docs/guide/links.md); rationale: [docs/internals/links.md](docs/internals/links.md).
- `ContentBlocks\Transfer\ExportFilenameProviderInterface` — names the exported zip (`getFilename(ContentArea): string`, any text: `ExportFilename` cleans it, adds `.zip`, and sends accents through `filename*`; blank → the default `content-area-{id}-{date}-{time}`). Sandbox: `App\ContentBlocks\Transfer\PageExportFilenameProvider` (the page title), pinned by `transfer.spec.js`.

## Server-side events

`ContentBlocks\Event`, in **before/after pairs**: `{Before,After}ContentArea{Publish,Discard}Event` (area + `PublishContext`, dispatched by `EventDispatchingPublisher`, the **outermost** decorator of `ContentAreaPublisherInterface` at priority -1024: *before* ahead of every decorator, *after* once i18n and host decorators have committed, even for a replaced publisher) and `{Before,After}Block{Save,Delete}Event` (block + area, from `BlockComponent::persistDraft()` and `BlocksController::delete()` only; draft events; `BeforeBlockSaveEvent` carries the `data` about to be written), `{Before,After}Section{Save,Delete}Event` (section + area, from `SectionSidebarController::settings()` and `SectionsController::delete()`; `BeforeSectionSaveEvent` carries the `settings`), and one `{Before,After}ContentInsertEvent` pair for paste / section template / import (both paths) / replace, with `origin` (`ContentInsertOrigin` string constants, not an enum, so an origin can be added) and, after, the `sections` and `blocks` created, found by difference (`InsertedContent`, `@internal`). **Before events are refusable** (`RefusableEvent::refuse(string)`, every listener still runs, reasons collected): the publisher throws `ActionRefusedException`, every refusing endpoint answers `409 {error: "refused", message, reasons}` (`EventRefusal`) (snackbar via `cb-builder#_saidRefused`), and a refused save sets `BlockComponent::$refusal` (rendered above the form, `data-cb-block-refusal`) and emits the internal `cb:block:refused`. After events come after the flush. Sandbox: `App\EventListener\E2eRefusalListener` (cookie `cb_e2e_refuse`), pinned by `event-refusal.spec.js`. Guide: [docs/guide/events.md](docs/guide/events.md); rationale: [docs/internals/publishing.md](docs/internals/publishing.md#publish-events).

See [packages/content-blocks/README.md](packages/content-blocks/README.md) for full examples.

## Content schema for AI

`ContentBlocks\Schema` builds one JSON document (`content-blocks/schema-v1`) telling a language model what it may write into an area: `structure`, `layouts` (presets per column), `palette` (tone + `role`), `sectionStyles` (`role`, never their settings), `blocks` (label, category, purpose), `examples` (latest saved sections, `SectionTemplateExamples`: same `content_version`, readable format, registered types only, reserved `_` keys stripped) and `schema`, a pure JSON Schema of the output: `{"sections": [section-v1…]}`, a `oneOf` of `block.<type>` defs, `blockStyling` and `sectionSettings` written once under `$defs`. Each block's data schema is **derived from its form** by `FormSchemaMapper` (built like the paste replay builds it: model values, constraints folded in, labels translated, untranslated keys dropped), so it cannot drift; a type with its own data mapper gets a `FieldSchemaContributorInterface` (core: `PaletteColorFieldSchema`, `UploadFieldSchema`; kit: `RichTextFieldSchema`), autoconfigured, core ones last. Intent is the one hand-written part: optional `BlockPurposeInterface` (every kit block), overridden by `content_blocks.schema.block_purposes`; `role` on palette entries and section styles. Exposed as `content-blocks:schema` (`--area --locale --examples --only --compact`) and `GET /area/{id}/schema` (`content_blocks_area_schema`, canEdit, `?examples=` ≤ 10). `sections: hidden` → one full section, no settings, no examples. Guide: [docs/guide/content-schema.md](docs/guide/content-schema.md); rationale: [docs/internals/content-schema.md](docs/internals/content-schema.md).

**AI actions** (`ContentBlocks\Ai`, core, no satellite: no tables). Seam `AiProviderInterface` (autoconfigured, first one answers, **none ships**; sandbox: `App\Ai\DemoAiProvider`, offline/deterministic, cookie `cb_e2e_ai_off` refuses actions) with `rewriteText(TextRequest)`, `describeImage(AltTextRequest)`, `generateContent(ContentRequest)` (gets the area's `ContentSchema`, the draft sections, `maxSections`, the host `brief` from `AiBriefProviderInterface`). Actions `rewrite`/`shorten`/`tone` (✦ beside prose: `cb_translatable` text/textarea, not URL/email), `alt_text` (✦ beside a field named `alt` next to an image upload), `add` (topbar **Generate** dialog: one or more sections after the selected one, or at the end; the model decides how many, ≤ `ai.max_sections`), `edit_section`/`edit_page` (revise what is there: the provider gets `ContentRequest::$current`; a revised section takes its old one's place, deleted only once something survived; `edit_section` also from a ✦ on the preview's section toolbar, offered after the builder posts `cb:ai:capabilities` on `cb:ready`), `apply` (`content-blocks:ai:apply`). **Off by default**: needs `content_blocks.ai.enabled: true` (shorthand `ai: true`; the sandbox sets it) **and** a provider, folded into the `content_blocks.ai.actions` parameter (all false when not enabled, `apply` included). Once on, **each one switched off on its own**: `content_blocks.ai.actions.<action>: false` **and** the provider's `supports()`; `AiFeatures::isEnabled()` is the single answer, a disabled action has no UI and its endpoint (`POST /area/{id}/ai/{text,alt-text,content}`, CSRF + canEdit) answers 404. Field proposals are shown as text and written only on *Replace*, through `cb:field:set` (cancelable; the kit's TinyMCE/CKEditor take it) then `input`+`change`; text requests bypass the mutation queue. The way back in is `GeneratedContentWriter` = the paste path (`ClipboardPaster`: structure + `BlockDataReplayer`), `format` filled in, section settings whitelisted by `SectionSettingsType` keys, `fixed` → 409 `sections_locked`, `hidden` → blocks appended to the one column, replace = draft deletes; journalled as one undo step, in both immutability nets. Field option `cb_ai` (`text|html|alt|false`) or `attr data-cb-ai="off"` (the kit's `html_raw`). Guide: [docs/guide/ai.md](docs/guide/ai.md); rationale: [docs/internals/ai.md](docs/internals/ai.md).

## Replace-content flow

Editors can overwrite an area's content with another area's content via the topbar "Insert content" button (`cb-shell__replace`). Backend endpoints:

- `GET /_content-blocks/area/{id}/replace-candidates?q=&page=` — filtered/paginated list (10 per page + 1 sentinel for `hasMore`), excludes the target area itself. Labels come from `ContentAreaProviderInterface::getLabel()`.
- `POST /_content-blocks/area/{id}/replace-with/{sourceId}` — soft-deletes the target's existing sections and inserts deep clones (`SectionCloner`) of the source's non-deleted sections in `previewPosition` order. Writes to draft only — publish commits the swap, discard reverts.

`ContentArea::updatedAt` is auto-touched by `ContentBlocks\Doctrine\ContentAreaTouchListener` (Doctrine `onFlush`) whenever any descendant Section / Column / Block is inserted, updated, or deleted. The default provider uses it for "latest-first" ordering.

When upgrading existing projects, add a migration for `cb_content_area.updated_at` (see [apps/content-blocks-sandbox/migrations/Version20260518120000.php](apps/content-blocks-sandbox/migrations/Version20260518120000.php) for the SQL).

## Copier / coller (presse-papier)

`Ctrl/Cmd-C` copie **ce que la sidebar a d'ouvert** — cliquer un élément ouvre sa sidebar, donc la sidebar *est* la sélection (`data-cb-sidebar-block-id` / `-section-id`), il n'y a pas de second état de sélection à tenir synchronisé. `Ctrl/Cmd-V` colle. **Fonction clavier-seule** : aucun bouton de toolbar, aucune entrée de menu. Le raccourci marche aussi depuis l'iframe (l'overlay le relaie par `cb:clipboard:copy-requested` / `paste-requested` ; la preview ne détient aucun état de presse-papier) et s'efface devant le texte de l'éditeur : focus dans un champ, ou n'importe quelle sélection de texte non vide. Une copie ne change rien à l'écran, donc elle est **accusée dans le snackbar** — la même barre que l'offre d'annulation, bouton masqué (`_notify`).

Placement, décidé côté serveur d'après la sélection transmise :

| Portée | Sélection | Destination |
|---|---|---|
| section | une section | juste après elle |
| section | un bloc | juste après la section de ce bloc |
| section | rien | fin de la zone |
| bloc | un bloc | juste après lui, dans sa colonne |
| bloc | une section | fin de sa **première** colonne |
| bloc | rien | refus motivé (`no_target`) — pas de devinette |

Endpoints : `GET /_content-blocks/section|block/{id}/copy` (canEdit sur la source) renvoie l'enveloppe ; `POST /_content-blocks/area/{id}/paste` (CSRF + canEdit sur la zone **cible**, qui pour un collage inter-zones n'est pas celle d'origine) écrit **en draft** — Publish valide, Discard annule. Les ids de cible du body sont résolus *contre la zone cible*, donc un body forgé ne peut pas placer du contenu dans une zone qu'on n'édite pas.

**Le presse-papier vit dans le `localStorage`** (clé `cb-builder.clipboard`) : c'est ce qui fait survivre une copie au changement de page — et ce qui rend le payload **entrant, pas fiable**. D'où le rejeu strict : chaque bloc collé repasse par son propre form (`ContentBlocks\Clipboard\BlockDataReplayer`), donc une clé non déclarée n'atteint jamais `Block.data`, et une valeur refusée par le form est ramenée au défaut du type puis signalée (`droppedFields`) plutôt que de coûter le bloc entier.

Deux pièges que le replayer traite explicitement, à connaître avant de le modifier :
- **`submit()` attend la forme *postée*, pas la forme *modèle***. `styling.backgroundColor` est stocké `'#eb0540'` alors que `PaletteColorType` est composé avec data mapper : soumettre la valeur stockée telle quelle raterait sur tout champ de ce genre. Le replayer construit donc un premier form *sur le payload* qui sert de **convertisseur** (modèle → vue), puis soumet le résultat à un form construit **sur les défauts**, seul juge de la validité.
- **Les clés déclarées mais non éditables** (dans `getDefaultData()` sans champ de form) passent verbatim — même règle d'union que `BlockDataKeys`. Les `_id` d'entrées de collection, eux, ne traversent pas : `CollectionItemIds::backfill()` en frappe de nouveaux, un bloc collé étant un nouveau bloc.

**Versions de contenu** : une entrée copiée sous un autre `content_version` est **refusée net** (`incompatible_content_version`) et le presse-papier est vidé — une copie coûte quelques secondes à refaire, contrairement à un modèle de section stocké, qui lui passe par `ContentVersionUpgraderInterface`.

## Action history — Ctrl/Cmd-Z

Between the delete snackbar (one delete, six seconds) and Discard (the whole
unpublished draft, irreversibly) there was nothing. `Ctrl/Cmd-Z` walks back
through the current builder session's actions one at a time;
`Ctrl/Cmd-Shift-Z` and `Ctrl-Y` walk forward — relayed from the iframe, one chord
table (`shortcutIntent`) for both paths, every refusal said in the snackbar.

**A topbar pair (`↶ ↷`) drives the same two methods**, unlike the clipboard's
keyboard-only rule: a greyed button answers "is there anything to undo?" before
the gesture, and on a touch device there is no `Ctrl-Z` at all. Greyed, never
hidden — the opposite of Discard beside it, which is hidden until actionable
because it is destructive. State is mirrored rather than recomputed:
`_applyDraftState` turns any mutation into "undoable, no redo left" (that *is*
`dropUndone()`), undo/redo pass the server's real counts, and only the starting
state comes from the server via `cb_history_state(area)` — the stack is a table,
so a reload can legitimately open with an undo available.

**Discard now reads "Revenir à la version publiée" / "Revert to published".**
Next to an undo arrow, "Annuler les modifications" was the same verb for two
unrelated scopes; naming the destination is also the more honest description.

**Undo yields less than copy, and the difference is deliberate.** Copy stands
back from any focused field and any live selection; undo stands back only from
an element with an undo stack of its own (`_hasNativeUndo`: textarea, text
input, contenteditable — which is what TinyMCE and CKEditor are). A `<select>`
or a colour swatch has none, so the chord is the builder's there; requiring a
blur first was a rule nobody could guess. Because the chord now fires mid-edit,
`_runHistory` **flushes the open form first** (`cb-autosave`'s `flush()`, then
waits for the save's event) — otherwise an edit still inside the debounce window
would be journalled *after* the undo it was meant to be.

An entry is **not an area snapshot**: it is the pair of state assignments that
move the draft between before and after, obtained by reading the same fields
twice around the mutation and diffing them (`AreaStateSnapshot`). Diffing rather
than declaring is the point — `paste` and `replace-with` need the ids they
*produced*, and a diff gets those for free. Two scopes: **structure** (every
section/column/block: `deleted`, `previewPosition`, `layout`, `preset`, a
block's column and its published twin) and **values** (one entity's `draft_data`
or `draft_settings`). Structure carries **no payload** because a creation is
inverted by the draft `deleted` flag rather than by removing the row.

`ActionJournal::record()` wraps the mutation as a closure, so a controller's
early returns need no special handling: they produce an empty diff, and **an
empty diff records nothing**. Wrapped: `BlocksController`, `SectionsController`,
`ClipboardController`, `ReplaceController`, `SectionTemplateController`,
`ImportExportController`, `SectionSidebarController` and
`BlockComponent::persistDraft()`.

Three rules to know before touching it:
- **Refused, never guessed.** Undo runs only if the draft still matches the
  entry's after-state (`StateApplier::matches()`); a missing row counts as a
  mismatch. That is what keeps two editors — or two tabs — from silently
  undoing each other.
- **The open sidebar is ruled on, not reset.** Closing it on every undo cost the
  editor their place for a step three sections away. The builder now sends what
  it has open and `SidebarOutcome` answers `keep` / `reload` / `close` — the
  server's call because ancestry decides it (a section delete marks the section,
  not its blocks) and because only some op fields are ones a form renders. No
  verdict means close, so an older server degrades safely.
- **The stack is the hashed HTTP session**, keyed per area, in `cb_action_log`.
  Not a client id: the sidebar's block editor is a Live Component whose requests
  the package does not compose, so a custom header would have missed every block
  edit. Needs a migration for existing projects.
- **Publish and Discard empty it** (`JournalPruningPublisher`, decorating the
  concrete `ContentAreaPublisher` so the i18n decorator of the interface still
  wraps it). Sidebar autosaves are coalesced per entity so a paragraph of typing
  is one step, bounded by both an idle window and a total span.

Endpoints `POST /_content-blocks/area/{id}/{undo,redo}` (CSRF + canEdit), always
200 — "nothing to undo" is an answer, not a failure. Full rationale:
[docs/internals/history.md](docs/internals/history.md).

## Security

### Access Control (IDOR protection)

ContentBlocks does not know the host app's auth model. It exposes an `AccessCheckerInterface` that the app must implement.

- **Default**: `DenyAllAccessChecker` — blocks all access (secure by default)
- **Dev/sandbox**: `AllowAllAccessChecker` — allows everything. The main sandbox wires `App\Security\E2eAccessChecker` instead: the same, except the area named by the `cb_e2e_deny_area` cookie (debug only), so Playwright can pin a refused `canEdit()` (`replace-candidates-access.spec.js`)

**Setup in host app:**
```yaml
# config/services.yaml
ContentBlocks\Security\AccessCheckerInterface:
    class: App\Security\PageAccessChecker
```
```php
use ContentBlocks\Security\AccessCheckerInterface;
use ContentBlocks\Entity\ContentArea;

final class PageAccessChecker implements AccessCheckerInterface
{
    public function canEdit(ContentArea $contentArea): bool
    {
        // Check that the current user owns the Page linked to this ContentArea
    }
}
```

Every AJAX controller under `/_content-blocks/*` (`AreaController`, `BlocksController`, `SectionsController`, `BlockSidebarController`, `SectionSidebarController`, `ClipboardController`, `ReplaceController`, `ImportExportController`, `SectionTemplateController`, `TreeController`, `SchemaController`, `AiController`, `HistoryController`, `ViewportOrderController`, `UploadController`, `LinkController`) and the `BlockComponent` Live Component call `canEdit()` before any mutation. For a cross-area paste, the check runs on the **target** area, not the source.

### CSRF Protection

AJAX controllers (`/_content-blocks/*`) require a `X-CSRF-Token` header validated against the token id `content_blocks`.

The token is rendered in `@ContentBlocks/builder/shell.html.twig` via `{{ csrf_token('content_blocks') }}` on the `data-cb-csrf-token` attribute. Stimulus controllers read it with `closest('[data-cb-csrf-token]')`.

**Host app requirements:**
- `session: true` in `framework.yaml` (needed for session-based CSRF tokens)
- `csrf_protection: enabled: true` (Symfony 7.x default is stateless — the token id `content_blocks` falls through to the session-based fallback automatically)

### Firewalls

If the host's admin area is behind a firewall **separate** from the front-office, extend that firewall's pattern to cover `/_content-blocks/*` — otherwise the builder's AJAX calls run unauthenticated and the user loses their session during a builder action:

```yaml
security:
    firewalls:
        admin:
            pattern: ^/(admin|_content-blocks)
```

Or move the mount instead. `/_content-blocks` is only the default: `config/routes.php` imports two prefix-free files, `config/routes/editor.php` (every builder endpoint) and `config/routes/public.php` (the CSS/JS **public pages** link, which must stay outside any firewall). A host importing `editor.php` under `/admin/...` needs no extra pattern. Route **names** are unchanged either way. Nothing in the package spells the path: the shell carries `data-cb-api-base` from `cb_api_base()` (derived from the router, app base URL included), the three Stimulus controllers that fetch read it, and PHP generates URLs by route name. The main sandbox mounts the editor routes under `/admin/content-blocks`, so the whole Playwright suite runs against a moved mount (`host-route-prefix.spec.js` pins it), while the Encore sandbox keeps the default. Guide: [docs/guide/routing.md](docs/guide/routing.md).

### Expired session

A firewall's login redirect answering a builder call used to reach `fetch()` as a `200` login page: the section form reported a save that never happened and the preview reloaded onto an unrelated page. `SessionExpiredResponseListener` (priority 10, ahead of Live's redirect handling) turns a redirect answering a **fetch** on a package route or a `ContentBlocks:` Live Component into `401 {"error":"session_expired"}` + `X-Content-Blocks-Session: expired`; navigations keep their redirect. Client side, `isSessionLoss()` (401, that header, or `response.redirected`) raises a *Session expired* banner instead of the save error, `reload()` is a no-op until the session is back, and the autosave baseline resets. The first interaction after `sessionCheckAfter` (60 s) idle asks `GET /area/{id}/state`, which also returns `csrfToken` (a renewed session has a new one); once live again the open form is flushed and the preview reloads. No keep-alive. The sandbox simulates the firewall with `App\Security\E2eSessionExpirySimulator` (cookie `cb_e2e_session=expired`), pinned by `session-expiry.spec.js`. Rationale: [docs/internals/frontend.md#an-expired-session-is-said-not-followed](docs/internals/frontend.md#an-expired-session-is-said-not-followed).

### Block Data Sanitization

**The block's Symfony form _is_ the whitelist + validator.** A block's `data` is
never written raw: `BlockComponent::persistDraft()` submits the form built by
`buildForm()`, and only on success writes `$form->getData()` to the draft (see
[packages/content-blocks/src/Twig/Component/BlockComponent.php](packages/content-blocks/src/Twig/Component/BlockComponent.php)). Two guarantees fall out of this:

- **Key whitelist**: the compound form only maps its declared children, so an
  unexpected key in the POST is dropped — it never reaches `data`.
- **Value validation**: each field's `constraints` (e.g. `Assert\Choice`,
  `Assert\Length`) run on submit, and an invalid value is never written: that
  field keeps its stored value while the valid ones save (`validData()`), and
  errors show only on fields the editor touched (`validatedFields`). A
  form-level error still holds the whole save. Nested collections validate via
  their `entry_type`'s own constraints. Rationale:
  [docs/internals/forms.md#an-invalid-field-does-not-hold-the-others](docs/internals/forms.md#an-invalid-field-does-not-hold-the-others).

There is **no** `getAllowedDataKeys()` / `sanitizeData()` / `processData()` hook —
a custom block secures its data purely by what it declares in `buildForm()`
(fields + constraints). The kit's `AbstractKitBlock::choiceConstraint()` derives
an `Assert\Choice` from the field's full coded choice set for exactly this reason.

**Raw-HTML caveat**: the kit's `html_raw` block renders `{{ html|raw }}`, so it
trusts its editors — it is **disabled by default** (`content_blocks_kit.blocks.html_raw.enabled: false`)
and must be opted in.

**Render-time guards** — import, section templates and translations write block
data without the form, so the views hold on their own: `rich_text` goes through
`cb_kit_rich_html` (`symfony/html-sanitizer`, service
`content_blocks_kit.rich_text_sanitizer`), every kit link through
`cb_kit_safe_url` (http(s)/mailto/tel/scheme-less; `SafeLinkConstraint` on save),
and every colour written into `style` through `CssColor::safe()` / `cb_css_color()`.
An import keeps block data verbatim but its layout/preset/type go through
`RestoredStructure`. Guide: [docs/guide/security.md](docs/guide/security.md).

### File Upload

Upload endpoint `/_content-blocks/upload` (core, `ContentBlocks\Controller\UploadController`) validates: CSRF token, file size, MIME whitelist — both configurables via `content_blocks.upload.max_size` / `.allowed_mime_types`. The file is posted with the builder's `area` (`data-cb-area-id` on the shell) and `canEdit()` is checked on it. SVG is **not** in the default list (a scripted SVG on the site's origin is stored XSS). `LocalFileStorage` confines every stored path to the real upload directory (no `..`, no symlink out): a stored path is editor input, and the exporter reads it into the zip.

`ContentBlocks\Storage\FileStorageInterface` is the abstraction for file storage (core — plus dans le kit) :
- **Default**: `NullFileStorage` — throws (forces app to configure)
- **Provided**: `LocalFileStorage` — local filesystem, activé par la config sémantique :

```yaml
# config/packages/content_blocks.yaml
content_blocks:
    upload:
        directory: '%kernel.project_dir%/public/uploads/content-blocks'
        public_prefix: '/uploads/content-blocks'
```

Pour S3/Flysystem : aliaser `FileStorageInterface` vers sa propre implémentation. Côté formulaire, `ImageUploadType` (core) rend le picker + preview via le widget `cb_image_upload` de `cb_form_theme.html.twig`. Le widget encadre sa preview dans une **drop zone** pointillée, avec une rangée d'actions dessous : *Choisir une image*, *Retirer* (seulement s'il y a une valeur), et un toggle 🔗 qui révèle le chemin brut. Trois entrées, un seul écrivain (`_setValue`) : picker, drop (même endpoint / token CSRF / limites ; compteur de profondeur pour que le surlignage survive au survol des enfants, interception uniquement des drags porteurs de fichiers, filtrage client sur le `accept`), et **collage de chemin** — aucun upload, valeur stockée telle quelle sauf une URL absolue sur l'origine du builder, réduite à son path. Une telle valeur vit hors de `FileStorageInterface` : l'export/import ne l'embarque pas. L'export/import d'assets passe par `FileStorageAssetResolver` (core), branché par défaut sur `AssetResolverInterface`.

### Cycle de vie des assets — on ne supprime jamais en réaction à une action éditeur

Supprimer un bloc ne supprime pas son fichier, et Publier non plus. Ce n'est pas
un oubli : `deleted` est un **drapeau draft**, donc la page publiée rend encore
ce bloc et Discard le ressuscite — délier le fichier là casserait une page en
ligne. Et même au Publish, le fichier peut rester atteignable par le jumeau
publié/draft, par un autre bloc après un copier/coller (le presse-papier
duplique le **chemin** : deux blocs, un fichier), par une autre zone après un
Insert content, par un `cb_section_template` (payload = chemins en clair), par
une ligne i18n, ou par l'hôte lui-même. Tout compteur de références calculé à la
suppression est donc soit faux, soit aussi coûteux que le scan complet.

D'où **mark & sweep explicite** : `content-blocks:assets:gc` (rapport par
défaut, `--force` pour supprimer, `--retention=30` jours, `--format=json`). Deux
propriétés portent la sûreté — l'inventaire est **snapshoté avant** le marquage
(un upload concurrent n'est pas dans le snapshot, donc insweepable), et la
fenêtre de rétention couvre la vraie course : `/_content-blocks/upload` écrit le
fichier dès que l'éditeur le choisit, des minutes avant que le form du bloc ne
soit soumis. Aucun scheduler livré. Page de rapport **lecture seule** à
`/_content-blocks/assets/report` (404 par défaut, sans bouton supprimer : le
geste destructeur reste au shell).

Trois seams additifs : `AssetInventoryInterface` (énumération — volontairement
**pas** ajoutée à `FileStorageInterface`, que les hôtes aliasent ;
`LocalFileStorage` l'implémente), `AssetReferenceProviderInterface`
(autoconfiguré ; les deux sources du core y passent aussi, donc un provider
hôte est à égalité) et `AssetReportViewerInterface` (capacité globale sans
`ContentArea`, même forme que `SectionTemplateManagerInterface`).

**`AssetReferenceCollector` est la définition unique de « cette chaîne référence
un fichier »**, partagée avec l'exporteur — un détecteur qui en voit moins que
l'exporteur perd un fichier à l'export, un qui en voit moins que la réalité en
supprime un vivant. Il reconnaît trois formes, toutes présentes en données
réelles : valeur entière, **enchâssée dans du markup** (`<img src="/uploads/…">`
— invisible avant, d'où les images rich-text absentes des exports) et
**enchâssée *et* relative** (`../../uploads/…`, ce que TinyMCE écrit vraiment,
`relative_urls` étant actif par défaut : c'est le cas normal, pas un cas
limite). Piège à connaître avant de toucher aux providers : l'hydratation
scalaire de Doctrine **ne convertit pas** le type `json` — les colonnes
reviennent en chaîne brute, d'où `JsonPayload::decode()`. Un `is_array()` naïf y
faisait rapporter *zéro* référence, ce qui en balayage veut dire « tout
supprimer ». Doc : [docs/guide/asset-lifecycle.md](docs/guide/asset-lifecycle.md).

## Worker mode (FrankenPHP, RoadRunner, Swoole)

Worker mode is a supported deployment. The kernel boots once and the same
service instances answer every request, so **a property written while serving
one request is handed to the next visitor** — under whatever session, locale and
permissions that one carries.

The rule the three packages hold themselves to:

> A class that keeps mutable state is either **resettable** (`ResetInterface`,
> which autoconfiguration tags `kernel.reset` and `services_resetter` clears on
> `kernel.terminate`) or explicitly **declared** as not request-scoped — a value
> object, or an index of tagged services identical for every request.

Two enforcement halves, deliberately different in kind:

- **Static** — one `tests/Worker/CrossRequestStateTest.php` per package, built on
  `ContentBlocks\Testing\CrossRequestStateScanner` (shipped in core `src/`, so a
  host can point it at its own code). `unaccountedFor()` returns classes that
  keep state without qualifying; `staleDeclarations()` returns entries that no
  longer describe anything, so the allowlist cannot rot into folklore. Adding a
  service with an undeclared cache fails the suite instead of producing a bug
  that reproduces on the third page view in production.
- **Runtime** — `apps/content-blocks-sandbox/bin/worker-smoke.sh` boots the
  sandbox under a real FrankenPHP worker (`Caddyfile.worker` +
  `public/frankenphp-worker.php`, single worker on port 8005) and asserts: the
  request counter increases (otherwise the script silently ran in classic mode
  and proves nothing), seven public URLs render byte-identically across three
  interleaved passes, the builder and workbench still answer, and **a content
  change written straight to the database is visible to the very next request**.
  That last one is the only assertion that catches a stale cache — identical
  bytes prove a cache is stable, not fresh. Removing `TranslationStore::reset()`
  fails there and nowhere else.

Practical consequences when writing package code or a custom block: block types,
decorators, resolvers and providers are **shared services** (never stash the
element being rendered on `$this`); never hold an entity in a service property
across a request boundary (the EntityManager is cleared and the reference goes
detached, quietly serving last request's values); read the request through
`RequestStack` per call. Full guide: [docs/guide/worker-mode.md](docs/guide/worker-mode.md).

## Choix Techniques

- **Doctrine ORM** pour la persistance
- **Attributs PHP 8** pour le mapping Doctrine et l'auto-enregistrement des blocs
- **Content from code**: `ContentManipulatorInterface` (`ContentBlocks\Content`) adds, moves, duplicates, deletes and restores sections, columns and blocks — draft only, never flushes, persists new nodes; `ContentManipulationException::$reason` on refusal. The Blocks/Sections/Columns controllers delegate to it and keep HTTP (CSRF, canEdit, journal, events); paste, templates, import and replace build from a payload (`RestoredSectionBuilder`, `@internal`, shared by the importer and the instantiator) and place with `insertSection()`/`insertBlock()`. `DraftOrder` (`@internal`) is the single "live siblings by previewPosition" rule: append = max+1 incl. deleted, insert/move = dense 0..n. Rationale: [docs/internals/content-manipulation.md](docs/internals/content-manipulation.md).
- **One Live Component + AJAX controllers + Stimulus**: `BlockComponent` edits a block's form (the form is the whitelist); every structural change (sections, columns, blocks, reorder) goes through the `/_content-blocks/*` controllers driven by `cb-builder`; Stimulus owns the DOM (drag & drop, third-party editors).
- **Règle d'architecture UI** : Live Component pour le CRUD, Stimulus pour le DOM. Ne pas utiliser de LiveAction pour des opérations qui réordonnent des composants Live enfants (morphdom/Idiomorph ne gère pas le reorder de child Live Components avec `data-live-preserve`).
- **No CSS framework**: the builder chrome is themed by the `--cb-*` tokens, the kit by `--cb-kit-*` on `:root`; nothing loads Bootstrap (only the Sylius sandbox's own front does).
- **MySQL or PostgreSQL**: plain Doctrine, the browser suite runs on both in CI

## Installation & Lancement

> **Ports réservés** : `8001` et `8002` appartiennent aux fixtures Playwright
> (`playwright.config.js` démarre `content-blocks-sandbox` sur 8001,
> `playwright.encore.config.js` démarre `content-blocks-encore-sandbox` sur 8002).
> Les lancements manuels ci-dessous les évitent, sans quoi une suite de tests et
> un serveur de dev se disputent le port. `8005` est celui du worker FrankenPHP
> (`bin/worker-smoke.sh`), qui refuse de démarrer sur 8001–8004.

### 1. Sandbox Symfony

**Shortcut: the root `Makefile`** (logic in `scripts/demo.sh`). `make up` does
everything below (composer install, database created and seeded on first run,
schema kept in sync, assets built if missing) and serves the demo in the
background; `DEMO=main|sylius|encore|all` picks it (main on 8000, Sylius on
8003 `/admin/`, Encore on 8004). Also `make down`, `make status`, `make logs`,
`make reset` (empty a demo and reseed it: Showcase / Kit / Démo multilingue for
main, `app:demo:load` for Sylius, nothing for Encore), `make assets` (the three
sandboxes), `make test`. `make` alone lists them.

**The e2e suites never write into a demo.** Both Playwright servers start with
`SANDBOX_SUFFIX=_e2e`: database `<name>_e2e`, uploads under
`public/uploads/content-blocks_e2e`, emptied by the `webServer` command before
each run.
Rationale: [docs/internals/testing.md#the-suite-has-its-own-data](docs/internals/testing.md#the-suite-has-its-own-data).

By hand:

```bash
cd apps/content-blocks-sandbox

# Installer les dépendances (les packages sont en symlink)
composer install

# Configurer la base de données dans .env
# DATABASE_URL="mysql://user:password@127.0.0.1:3306/content_blocks_sandbox?serverVersion=8.0&charset=utf8mb4"

# Créer la base et le schéma
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:schema:create

# Lancer le serveur — le script routeur n'est pas optionnel : le serveur intégré
# traite toute URL qui ressemble à un fichier comme un asset statique, donc
# l'URL de cache paresseux de LiipImagine (/media/cache/resolve/…/photo.png)
# renvoie 404 au lieu d'atteindre le front controller. nginx/apache n'en ont
# pas besoin.
php -S 127.0.0.1:8000 -t public public/router.php

# Accéder à http://127.0.0.1:8000
```

C'est aussi la sandbox **LiipImagine** : elle aliase `ImageUrlResolverInterface` vers `App\Image\LiipImagineImageUrlResolver` (~40 lignes) et déclare quatre filter sets `cb_w400/800/1200/1600` en `format: webp`, `quality: 72`. Toute image du kit y sort donc en WebP dimensionné, avec `srcset` — sans override de template. C'est la démo exécutable de la recette [docs/guide/recipes/liip-imagine.md](docs/guide/recipes/liip-imagine.md), gardée par `assets/test/e2e/image-optimization.spec.js` (upload réel → page publique → octets RIFF/WEBP décodés). Corollaire CI : le job Playwright a besoin de l'extension `gd`.

### 2. Sandbox Sylius

```bash
cd apps/content-blocks-sylius-sandbox

# Installer les dépendances
composer install

# Configurer la base de données dans .env
# DATABASE_URL="mysql://user:password@127.0.0.1:3306/content_blocks_sylius?serverVersion=8.0&charset=utf8mb4"

# Créer la base et le schéma
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:schema:create

# Lancer le serveur
php -S 127.0.0.1:8003 -t public

# Accéder à http://127.0.0.1:8003
```

### 3. Sandbox Encore

App volontairement minimale : **Symfony 6.4 + Doctrine ORM 2 + Webpack Encore**, sans AssetMapper (il est dans le `conflict` de son `composer.json`). Elle reproduit la forme d'un hôte Sylius 1.x et sert de fixture à `playwright.encore.config.js`.

C'est aussi la sandbox **CKEditor** : elle configure `rich_text` avec `editor: ckeditor` + `cdn: false`, et son entrée webpack importe `ckeditor5` pour le publier en `window.CKEDITOR`. Les deux autres sandboxes restent sur le défaut (TinyMCE via CDN), donc la répartition couvre les deux éditeurs *et* les deux modes de chargement. Corollaire pratique : c'est la seule suite e2e qui pilote un vrai éditeur sans toucher au réseau — d'où les specs CKEditor ici plutôt que dans la suite principale, qui doit bloquer le CDN pour être déterministe.

It also serves the public CSS in a cascade layer (`content_blocks.css_layer: content-blocks`), pinned by `e2e-encore/css-layer.spec.js`: the only sandbox where a host rule beats the package's whatever its specificity. Rationale: [docs/internals/assets.md#the-public-css-in-a-cascade-layer](docs/internals/assets.md#the-public-css-in-a-cascade-layer).

It is also the **Glide** sandbox: `ImageUrlResolverInterface` is aliased to `App\Image\GlideImageUrlResolver` (signed `/img/{path}` URLs, served by `App\Controller\GlideImageController`, WebP, `fit=max`), the runnable demo of [docs/guide/recipes/glide.md](docs/guide/recipes/glide.md), pinned by `e2e-encore/image-glide.spec.js`. Hence its `public/router.php` (a `/img/….png` URL would otherwise be taken for a static file) and `gd` in its CI job. The main sandbox stays the LiipImagine one: a host aliases a single resolver.

```bash
cd apps/content-blocks-encore-sandbox

# L'ordre compte : les liens npm `file:` pointent dans vendor/
composer install
npm install

# Configurer la base dans .env.local, puis créer le schéma
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:schema:create

npm run build
php -S 127.0.0.1:8004 -t public public/router.php

# Accéder à http://127.0.0.1:8004
```

Deux réglages dans son `webpack.config.js` méritent d'être connus, tous deux commentés sur place :
- `resolve.modules` += son propre `node_modules` — les repositories `path` de Composer symlinkent `vendor/klehm/*` vers `packages/*`, et webpack résout les imports depuis le *realpath* ; sans ça `sortablejs` est cherché depuis `packages/content-blocks/`. **Artefact monorepo uniquement** : une vraie install `composer require` écrit un répertoire réel et n'en a pas besoin.
- `resolve.tsconfig = false` — webpack 5.109 active la résolution tsconfig par auto-détection, et `@symfony/ux-live-component` livre un `tsconfig.json` qui étend un chemin n'existant que dans le monorepo symfony/ux. **Celui-là concerne tout hôte Encore**, pas seulement nous.

## Intégration dans un projet

Chaque application crée sa propre entité (ex: `Page`, `Product`) avec une relation `OneToOne` vers `ContentArea` :

```php
use ContentBlocks\Entity\ContentArea;

#[ORM\Entity]
class Page
{
    #[ORM\OneToOne(targetEntity: ContentArea::class, cascade: ['persist', 'remove'])]
    private ?ContentArea $contentArea = null;
    // ...
}
```

Les deux sandbox (Symfony et Sylius) suivent ce pattern avec une entité `App\Entity\Page` propre.

## Spécificités Sylius Sandbox

- Entité `Page` propre à l'app avec champ `enabled`
- Référence vers le `ContentArea` via relation `OneToOne`
- Grid Sylius configurée dans `PageGrid.php`
- Le ContentAreaBuilder est intégré dans la vue builder de la Page

## Tests

### Tests JS (dans `packages/content-blocks/`)

```bash
cd packages/content-blocks
npm install

# Tests unitaires (Vitest + jsdom)
npm run test:unit

# Tests E2E (Playwright — démarre la sandbox automatiquement)
npm run test:e2e

# Tests E2E du chemin d'install Webpack Encore (sandbox dédiée, port 8002)
npm run test:e2e:encore

# Les deux premiers
npm test
```

**On a dev machine, keep the load down.** Both Playwright configs run 4 workers
(`workers: 4`, CI included: its default would be 2 on 4 vCPU). CI also
splits each main-suite leg in two jobs (`--shard=N/2`).
Run heavy suites (Playwright, Lighthouse, benchmarks) under a memory and CPU
cap, one at a time, never in parallel with each other:

```bash
systemd-run --user --scope -p MemoryHigh=6G -p CPUWeight=20 npx playwright test
```

- **Vitest** : teste la logique des controllers Stimulus en isolation (DOM mock, fetch mock)
- **Playwright** : teste les flux complets dans un vrai navigateur contre la sandbox
- La sandbox (`apps/content-blocks-sandbox/`) sert de **fixture** pour Playwright (`webServer` dans `playwright.config.js`), sur le port 8001, as its own `_e2e` instance (database + uploads), reset before each run
- **Every spec imports `test` from `assets/test/e2e/helpers/test.js`**, never `@playwright/test` directly: its automatic fixture makes a retry wait for the fixture server (restart loop + orphan workers killed). **The fixture server is `php -S` locally and php-fpm behind Caddy on CI** (`E2E_SERVER=fpm`, `scripts/e2e-server.sh`, shared command in `playwright.server.js`): `php -S` segfaulted on CI, and FrankenPHP's binary would impose its own PHP on the 8.3 jobs. Rationale: [docs/internals/testing.md#the-fixture-server](docs/internals/testing.md#the-fixture-server)

**Deux suites Playwright, deux rôles distincts** :

| Config | Fixture | Couvre |
|---|---|---|
| `playwright.config.js` | `content-blocks-sandbox` — Symfony 7/8, AssetMapper | le **comportement** du builder (195 tests; CI also runs it on PostgreSQL 16) |
| `playwright.encore.config.js` | `content-blocks-encore-sandbox` — Symfony 6.4, ORM 2, Webpack Encore | le **chemin d'installation** sous un bundler qu'on ne développe pas au quotidien, + l'éditeur rich-text bundlé par l'hôte + the Glide recipe (8 specs) |

La suite Encore reste volontairement petite : tout ce qui passerait à l'identique sous les deux bundlers appartient à la suite principale. Elle existe parce qu'un bug de boot (le prepend `asset_mapper` inconditionnel) a pu vivre longtemps sans qu'aucun test ne le voie — la sandbox met `symfony/asset-mapper` dans son `conflict` Composer pour que la jambe ne puisse jamais redériver vers le chemin déjà couvert.

### Tests PHP

```bash
cd packages/content-blocks
./vendor/bin/phpunit
```

### Analyse statique (PHPStan + php-cs-fixer)

L'outillage vit **à la racine** du monorepo, pas dans chaque package : le
`composer.json` racine path-requiert les trois packages, donc une seule install
donne toutes les dépendances et un seul autoloader pour les trois `src/`.

```bash
composer install                                   # à la racine
vendor/bin/phpstan analyse                         # niveau 8, doit être vert
vendor/bin/php-cs-fixer fix --dry-run --diff       # style, doit être vert
```

- **PHPStan niveau 8**, avec `phpstan-doctrine`. Deux réglages assumés dans
  [phpstan.dist.neon](phpstan.dist.neon) : `treatPhpDocTypesAsCertain: false`,
  parce que `block.data` est du JSON d'âge inconnu lu défensivement et qu'un type
  déclaré dit ce que l'écrivain a promis, pas ce que la ligne contient ; et un
  `ignoreErrors` sur le décalage association nullable / FK NOT NULL, qui est le
  motif Doctrine normal (l'entité existe avant d'être rattachée).
- **Le niveau 9 n'est pas visé** : il durcit `mixed`, ce qui est structurellement
  hostile à un page builder dont le domaine *est* du JSON libre (198 erreurs au
  niveau 10 contre 0 au niveau 8).
- **php-cs-fixer** est en ruleset restreint (PSR-12 + une poignée de règles), et
  **pas** `@Symfony` : celui-ci réécrit 204 fichiers dont ~90 % de `yoda_style`
  et `concat_space` — du goût, payé en `git blame`.
- Un `@throws` sur une méthode privée n'est pas décoratif : c'est ce qui a fait
  disparaître un faux « Dead catch » sur une branche bien vivante de
  [ClipboardController](packages/content-blocks/src/Controller/ClipboardController.php).

### BC check (roave)

```bash
scripts/bc-check/run.sh            # the three packages vs the last v* tag
```

Runs `roave/backward-compatibility-check` on a copy of each package, restricted
to the classes named under *What is covered* in
[docs/guide/backward-compatibility.md](docs/guide/backward-compatibility.md)
(the rest is marked `@internal` in the copy). CI job `bc-check` gates the split.
An intended break goes in `scripts/bc-check/baseline/<package>.xml`. Rationale:
[docs/internals/bc-check.md](docs/internals/bc-check.md).

### Worker mode (FrankenPHP)

```bash
cd apps/content-blocks-sandbox
./bin/worker-smoke.sh          # requires the `frankenphp` binary
```

Boots the sandbox under a real worker and checks that nothing leaks between
requests. Not in CI (it needs the FrankenPHP binary and a database) — the static
half, `tests/Worker/CrossRequestStateTest.php` in each package, runs with the
normal PHPUnit suites. See the [Worker mode](#worker-mode-frankenphp-roadrunner-swoole) section.

## Release — bump the asset package versions

Each release sets `"version"` in `packages/content-blocks/assets/package.json` and `packages/content-blocks-kit/assets/package.json` to the tagged version (e.g. `1.0.0-RC12`). Yarn 1 refuses a `file:` dependency without one; `AssetPackageVersionTest` in both packages fails when the field is missing or behind the last CHANGELOG release.

**The docs site deploys on a stable tag only** (`docs.yml`: `v*`, not `v*-*`), so it never documents what Packagist cannot install yet. A docs change merged on master waits for the next release; to ship a fix between releases, run the workflow by hand on the latest tag. The `github-pages` environment allows `master` and `v*` tags.

## Workflow Claude — recompiler les assets après chaque tâche

Tout changement dans `packages/content-blocks/assets/` (Stimulus controllers, CSS, JS) ou `packages/content-blocks-kit/assets/` n'est servi qu'après recompilation dans **chacune des trois** sandboxes. Deux d'entre elles utilisent AssetMapper, la troisième Webpack Encore — la commande n'est donc pas la même.

**À chaque tâche** qui touche un fichier sous `packages/*/assets/`, Claude doit relancer les trois avant de conclure :

```bash
# Symfony sandbox (AssetMapper)
cd apps/content-blocks-sandbox \
  && rm -rf public/assets \
  && php bin/console cache:clear -q \
  && php bin/console asset-map:compile

# Sylius sandbox (AssetMapper)
cd apps/content-blocks-sylius-sandbox \
  && rm -rf public/assets \
  && php bin/console cache:clear -q \
  && php bin/console asset-map:compile

# Encore sandbox (Webpack)
cd apps/content-blocks-encore-sandbox \
  && php bin/console cache:clear -q \
  && npm run build
```

Si on ajoute un nouveau Stimulus controller, il faut aussi :
- Le déclarer dans **`packages/content-blocks/assets/package.json`** (et **non** dans le `package.json` racine du package — celui-ci ne sert qu'à vitest/playwright). C'est `assets/package.json` qui est lu par `Symfony\UX\StimulusBundle\Ux\UxPackageReader` **et** par `@symfony/stimulus-bridge` côté Encore : la clé `name` de chaque controller y décide de l'identifiant Stimulus, sans quoi le bridge le nomme `klehm--content-blocks--<name>` et le `data-controller` des templates ne matche plus.
- L'activer dans les `assets/controllers.json` des **trois** sandboxes.

Sans ces étapes, `asset-map:compile` échoue avec `Controller "@klehm/content-blocks/<name>" does not exist in the "klehm/content-blocks" package.`, et le build Encore avec `Controller "..." does not exist in the package and cannot be compiled.`

## Troubleshooting

### `could not find driver`
Installer l'extension PHP requise : `sudo apt install php-mysql` (ou `php8.x-mysql`)

### Live Components 404
Vérifier que les routes Live Components ont le prefix `/_components` dans `config/routes/ux_live_component.yaml`

### Twig Component "no matching namespace"
Vérifier `config/packages/twig_component.yaml` — le namespace `ContentBlocks\Twig\Component\` doit être mappé vers `@ContentBlocks/components/`

### Blocs non détectés
Vérifier que le bloc est dans un namespace chargé par le service container et que le fichier `config/services.php` du kit charge bien `ContentBlocks\Kit\Block\`

---

*Document maintenu à jour au fur et à mesure du développement.*
