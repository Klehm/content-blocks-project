# Roadmap

Planned and under-consideration work for ContentBlocks. This is a living document — items here are directions, not commitments, and may change. Shipped items move to the packages' `CHANGELOG.md`.

Legend: 🅿️ planned · 🤔 under consideration · 💡 idea

---

## Additive work for 1.x 🤔

`v1.0.0` shipped on 23 Sep 2026; its RC cycle is recorded in the packages' `CHANGELOG.md`. None of the items below breaks anything when it lands. They are what a reviewer comparing ContentBlocks to Sulu, Sonata Page or a Sylius CMS plugin will list.

All of them fit in 1.x under three rules:
- **No method is added to an existing interface.** A new capability is a new optional interface, the way `BlockPreviewHintInterface` is. The `bc-check` CI job holds the PHP side.
- **A host that does nothing sees the same page.** A change to what a page renders is opt-in, behind a config key; making it the default waits for 2.0.
- **Template variables and parameters are added, never removed or renamed.**

Not ranked yet:

- **Kit:**
  - logical properties (RTL)
  - common blocks still missing: quote / testimonial, spacer, map, social links, code

---

## SEO audit: target keyword checks 💡

**Shipped first:** the deterministic linter, as `klehm/content-blocks-seo` (heading outline, `alt` text, link text, paragraph length, on the draft page with the host's template; see its `CHANGELOG.md`).

**What is left is the second layer**: highlight the target keyword's occurrences in the preview, check its presence in the `h1`, the first paragraph and the headings, and its density. A `ContentArea` has no title, slug, meta description or keyword: the host's entity holds those. So the host supplies them through a provider interface in the SEO package, and without a provider this layer stays hidden, as machine translation does without an engine.

"Semantic verification and suggestions" belong to a third layer that needs a language model, through the [AI provider](docs/guide/ai.md) the host registers. Keep it out of the first two, so they stay offline and testable.

---

## AI: review the rendered draft 💡

AI actions and the content schema shipped in 1.6, both blind to the result: a model writes sections and never sees them. A review loop would render the draft with `cb_chrome=0`, capture it, have a model critique it and correct the sections through the same paste replay. Same stance as the rest: no engine ships, and where a page is sent is the host's decision.

---

## Publication history — revisions of a published page 💡 (on demand)

**The problem.** Publish is a one-way door. Discard rescues an unpublished draft, the snackbar one delete, `Ctrl/Cmd-Z` the current session — all three stop at the last publish. Once an editor has published there is no way back to what the page said last week short of restoring the database.

**Why this is an idea and not a plan.** No editor on any of the three hosts has asked for it. Every candidate that mattered in the RC cycle came from a host running the code, not from reasoning about it, and this feature is large enough that building it ahead of a real request is the wrong bet.

**What it would actually cost.** Assets turn out to be the *cheap* part, not the hard one:

- Uploaded files are never overwritten (`LocalFileStorage` names each one with random bytes), so a path in a revision always points at the bytes it pointed at.
- The GC is mark & sweep, not reference counting: a revision provider is the same ~45 lines as `SectionTemplateAssetReferenceProvider`, and without `assets:gc --force` nothing is ever deleted anyway.
- The real asset consequence is that **storage stops shrinking** while a revision references a file — which makes it a retention question, not an asset question.

The expensive parts are elsewhere:

- **Content versions.** `DenyOnMismatchUpgrader` refuses a known version gap by default, so every revision older than a `content_version` bump becomes unrestorable unless the host writes an upgrader. "Go back to last week" would silently stop working after every schema migration.
- **Translations** live in a side table, so each revision has to snapshot its rows too — as section templates and the clipboard now do, through `SnapshotExtensionInterface`.
- **Restoring over a dirty draft** needs a rule (refuse, or warn and overwrite) and UI to say it, and has to sit correctly with the undo stack.
- **Retention** is a config node, a pruning command and a default — another default frozen once shipped.

**If it is asked for, build the smallest step that answers the request, in this order:**

1. **A recipe, no package code.** The host decorates `ContentAreaPublisherInterface` and writes an export after each publish, stored wherever it likes. The export already embeds assets as base64 and, since RC6, translations; it re-imports into the draft. A restorable backup for ~30 lines of host code and zero package debt.
2. **"Revert to the previous publish" only.** One revision per area: a bounded table, no retention policy, a trivial asset provider. Covers the common case — "I just published a mistake".
3. **Full history**, only if 2 proves insufficient. Recording decorator on the publisher *after* the inner publish (so it sees what the i18n decorator committed), `SectionTemplateSerializer`-shaped payload (not the exporter's base64), restore through the `ReplaceController` walk into the draft — never a button that republishes directly.

---

## Adding to this roadmap

Keep entries outcome-oriented: what problem, what direction, and (for larger ones) a rough scope checklist. Move an item to the relevant package `CHANGELOG.md` when it ships, and delete it here.
