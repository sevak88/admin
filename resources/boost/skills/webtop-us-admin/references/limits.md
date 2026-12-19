# Known limits

What the package does not do. Check here before promising a feature, and build the workaround instead of looking for an option that does not exist.

## Lists and records

| Area | Not supported | Instead |
| --- | --- | --- |
| Sorting and search | `BelongsTo` and `MorphTo` columns cannot be sorted or searched. Sorting a translatable column does not fall back to the main language | Add a real column, or a `query()` that joins |
| Global search | `LIKE` matching only: no relevance ranking, typo tolerance or full-text index | |
| `HasMany` lists | No sorting, delete buttons, inline editing, bulk actions, filters, exports or duplicates, and a fixed page size from `perPage()`. Through relationships are read only | Link to the related resource's own list |
| `HasOne` sections | Read only: no unlink, delete or attaching. Nothing enforces one related record | A unique rule on the related foreign key |
| Bulk actions | Only the rows of one page, with no select all matching. Selection is lost on page change | A standalone action working on a query |
| Inline editing | Only on the main list. Tab does not move to the next cell. Rules comparing fields see only the edited value | |
| Exports | Run during the request, with no queue, so large exports stop at `maxRows()`. XLSX has one sheet with no widths, number formats or date cells. Not of selected rows | A standalone or bulk action returning your own download |
| Reordering | No order per group by another column, such as per menu, only per parent with `nested()`. Moves one page at a time, with no sending to the top. A unique index on the column breaks it. A nested list loads everything under each top level record of a page | |
| Filters | No saved filter sets. Relationship filters choose one record. No trashed filter: the recycle bin is separate | |
| Duplicates | One record at a time. The form copy leaves out uploads and `HasMany` records | `Duplicate::handle()` |
| Soft deletes | No bulk restore of selected records, no deleted-at column in the bin, no automatic purge | Schedule your own prune |
| Audit log | Only changes made through the admin. No page of every change across resources, no search, no undo. `HasMany` attach and detach, standalone actions and file library changes are not recorded | |

## Fields

| Area | Not supported | Instead |
| --- | --- | --- |
| Dates and times | No conversion to the viewer's timezone. Dates are picked, not typed. Time is always 24-hour. `Date` and `DateTime` have no minimum or maximum | |
| Prices | One currency per field, with no currency column per record and no conversion | |
| `Select::multiple()` | Needs a JSON column | `BelongsToMany` for a pivot table |
| `BelongsToMany` | The same record cannot be attached twice. Pivot rows have no order. Related records must use their primary key | |
| Rich text | Images by address only, with no upload, resizing or alt text. No tables, colours or alignment in the toolbars | `fullHtml()` keeps such markup in HTML written elsewhere, and SunEditor keeps it while editing |
| Markdown and code | No syntax colours. Markdown cannot be translatable and has no image upload | |
| Files | No upload progress bar. Saving while an upload runs keeps the previous file. `SVG` and other blocked extensions cannot be allowed per field. Abandoned uploads are never removed | Clear `uploads.temporary_directory` on a schedule |
| `Gallery` | No drag and drop, captions beyond alt text, thumbnails or picking from the library | |
| `Media` | One file per field: no multiple files, ordering or custom properties | |
| File library | No rename. Moving or deleting a file does not update records that use it. Search covers the current folder only, and very large folders are slow | |
| `Repeater` | No nesting. Items move with buttons only. Sub-fields cannot be translatable, only the whole list. No search or sorting by item values | |
| `Phone` | No country check, formatting or country picker | |
| `Address` and `Location` | One marker per field: no areas, routes or several points, and no list filter by distance. Moving the marker never looks up the address. No spatial `POINT` columns. OpenStreetMap tiles stay light in the dark theme | A `Repeater` cannot hold them, so use a related resource with its own `Location` for several points |
| Conditions | None inside repeater items or on tabs. No `requiredWhen()` beyond the field showing. Exports and the history ignore them | |
| `dependsOn()` | A callback cannot set another field's value, such as a price from a product. `MorphTo` options cannot be scoped | |
| Form layout | Sections cannot be nested. Columns hold fields only, all one width. Tabs cannot be nested and have no conditions | |
| Action forms | No uploads, `MorphTo`, `pivotFields()`, repeaters, `KeyValue`, `Address`, `Location` or `dependsOn()` | |

## Dashboard

- One dashboard for everyone: viewers cannot drag, hide or resize widgets, and a chosen range is not remembered.
- Aggregates are `count`, `sum`, `avg`, `min` and `max` of one column, filtered by one date column. Trends show one series, with no line for the previous period. Breakdowns group by one column of the resource's own table. Date grouping uses stored times, with no timezone conversion.
- Record lists have no paging, search or sorting by the viewer. Tables have no sorting and no policy check per row.
- For anything else, use `value()` or `Table::rows()` with your own query, or a widget type of your own.

## Access and accounts

- Permissions cover resource abilities, the file library, the dashboard and permissions you declare: no per-field or per-record permissions beyond policies.
- No invitations: whoever creates an admin sets the password.
- Turnstile is the only bot check: no hCaptcha or reCAPTCHA, and it shows always, not only after failed logins.
- Two-factor login cannot be required for every admin, has no remembered browsers, and offers no passkeys or SMS.
- The theme is kept per browser and the language per session, not per admin.
- No spatie/laravel-permission adapter.
- Backups need spatie/laravel-backup and read its default config only. There is no restore and no schedule from the admin: schedule `backup:run` and `backup:clean` yourself. A failed backup's details are in the log, not the screen.

## Interface and customising

- Only English ships. Other languages need their own files, and right-to-left layouts do not flip.
- Whole list, form and detail pages cannot be published, only their parts. To replace one, write your own with `views()`, see [customising.md](customising.md#screens-of-your-own). It covers a resource's screens only, with no new pages or routes. Slot components run in registration order.
- Published fields and parts need Node on that host, and only use Tailwind classes already in the admin's CSS.
- `admin:resource` generates upload columns as `Text`, and skips password and `_id` columns.
- Discovery does not scan subfolders of `app/Admin`: register those resources with `Admin::resources()`.
- Sidebar groups cannot be nested, and hold resources only: Backups, Logs and links to your own pages cannot join one. Add other links with the `sidebar.after-nav` slot point.
