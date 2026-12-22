# Paušalci workspace

## Pages and navigation

Laravel controllers return Inertia page names that match Vue files in `resources/js/Pages`. Wrap authenticated pages in `Workspace.vue` and keep navigation in `WorkspaceShell.vue`. Navigation visibility comes from `WorkspaceNavigation`. Controllers must check authorization independently.

## Lists and actions

Use `UiIcon` with a 16 px size for compact actions. Give icon buttons accessible labels. Preserve the record identity and actions when optional columns are hidden. `ListTools.vue` stores column choices by user and area in browser storage. Use stable field names and IDs for forms and filters. Keep selected rows on the current page only and show the selected count before confirmation.

For writes, scope records to the current account. Recheck permissions and linked documents under a database lock. Reject stale selections and roll back the batch if a record is unavailable. Show the resulting notice or validation message.

## Language

Use Serbian source labels with `tr()` in Vue and `__()` in Laravel. Add matching English and Russian keys in `lang/en.json` and `lang/ru.json`. Preserve user text, document identifiers, payment references, unit codes and external API keys as provided. Use the active locale for displayed amounts.

## Verification

Run `vendor/bin/pint --dirty`, `php artisan test` and `npm run build`. Check narrow and wide layouts, including long company names and multiline invoice items. Use isolated test accounts for payment, deletion and subscription scenarios.
