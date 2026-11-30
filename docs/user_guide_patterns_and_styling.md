# Datalynx User Guide — Patterns, Styling, and Tools

## Purpose of this guide

This guide covers advanced end-user configuration topics:

- Tools
- Field layouts
- Field behaviors
- Pattern tags (with examples)
- CSS integration
- JavaScript integration

Use this guide after your core fields, views, and permissions are stable.

---

## Tools in Datalynx

Datalynx includes helper tools for common admin workflows.

| Tool | What it helps with | Typical role |
|---|---|---|
| **Entry per user** | Creates one blank entry for each gradable user | Teacher, manager |
| **Download files of all entries** | Downloads entry files as a ZIP archive | Teacher, manager |

### How to run a tool

1. Open your Datalynx activity.
2. Click **Tools**.
3. Select the desired tool.
4. Review options and confirmation screen.
5. Click the execution button.
6. Verify results in the target view.

> **Important Note**  
> Run bulk-affecting tools in low-traffic times and verify output with a sample first.

---

## Field layouts (renderers)

Field layouts help standardize how field output appears across views.

### Typical use cases

- Consistent visual formatting for repeated field types
- Reusable output structure for teacher-facing lists
- Cleaner display text for student-facing entries

### Workflow

1. Open **Field layouts**.
2. Create or edit a layout.
3. Define display structure.
4. Save and apply in target views.
5. Verify with sample entries.

### Start from a preset

The field-layout editor includes a set of curated **Bootstrap-5 presets** so you do not have to build a layout from scratch. Pick a preset, apply it in one click, then hand-edit the result. Presets are grouped into families:

| Preset family | Good for |
|---|---|
| **Cards** | Card-style display blocks |
| **Inline** | Compact, label-next-to-value display |
| **Edit** | Tidy edit-mode input layouts |
| **Typographic** | Heading/emphasis-led text display |

> **Pro-Tip**  
> Apply a preset, save, and view it with a real entry before refining. Starting from a preset keeps spacing and responsive behavior consistent across your activity.

### Labels in edit layouts (accessibility)

When an edit template wraps the input with `#input`, put the visible label into the template as a `<label>` element before `#input`, for example:

```html
<label class="form-label fw-semibold">Purpose · Zweck</label>
<div class="form-text">Short description of the activity.</div>
#input
```

Datalynx attaches that first `<label>` to the input automatically (it adds `for="…"`), so screen readers announce the label and clicking it focuses the input. You do not need to know the input's id.

- Use a real `<label>` element, not a `<div>` or `<strong>`. Text in other elements is shown, but it is not linked to the input.
- If you write `for="…"` yourself, Datalynx leaves the label as it is and gives the input the label text as `aria-label` instead.
- If the template has no `<label>`, or the field is used without a layout, the input gets the field **description** as its accessible name, or the field **name** if the description is empty. Give fields a readable description when you use them without a labelled layout.
- Fields with several inputs (a url with link text, a time field with separate day, month and year menus) get the label on the first input; the other inputs get the label text plus their placeholder or menu caption, for example "Report link: Link text" or "Travel date: Month".
- Checkbox and radio options, date selectors and file pickers label themselves and are not changed.

### Fieldgroups

A **fieldgroup** bundles several subfields into one repeatable block (think of repeatable line items). Inside an entry template you can:

- Give each **subfield its own field layout and behavior**, using the usual `[[Subfield|behavior|layout]]` pattern, so a repeated row looks exactly how you want.
- Add a **totals row** for numeric subfields by putting a field format on the fieldgroup tag, for example `[[Mygroup:totals]]`. The format’s **Totals label** setting sets the text shown next to the totals (default “Total”).
- Set **Text of the add button** in the fieldgroup settings (for example “Add receipt”). Left empty, the button reads “Add row” (German “Zeile hinzufügen”), which fits every fieldgroup.

For screen reader users, each row of a fieldgroup in the entry form is a named group (“Financing plan, row 2”), and its delete button says which row it deletes. The name comes from the first `<label>` or heading in the fieldgroup’s edit layout, otherwise from the field description, otherwise from the field name, so give the layout a visible label or heading. After adding a row, the cursor moves to the new row; after deleting one, it moves to the previous row’s delete button.

---

## Field behaviors

Field behaviors let you control how fields behave in entry forms.

Typical controls include:

- Required vs not required behavior.
- Visibility by Moodle capability.
- Editability by Moodle capability.
- **Dynamic Context checks**: Define dynamic visibility/editability rules bypassing capabilities:
  - **Dynamic Check: Author**: Limits visibility or editability of a field strictly to the creator/owner of the entry.
  - **Dynamic Check: Mentor**: Restricts visibility or editability of a field strictly to the mentors assigned to the entry's group or team.
- **Availability conditions**: Show and allow editing of a field only when the value of one or more *other* fields in the same entry matches conditions you define (see below).

### Availability conditions

Availability conditions make a field appear (and become editable) only when other fields in the same entry hold the values you specify. This is what lets you build **progressive, branching entry forms** — for example, ask follow-up questions only after an earlier answer warrants them.

How it works:

- In the **Availability conditions** section of a field behavior, first choose the match mode: **When all conditions are met** or **When any condition is met**.
- Add up to **five** condition rows. Each row compares a *source field* against a value:
  **source field** + **is / not** + **operator** + **value**. The operators and value input are the same ones used by the search filters, so a condition like *Diet contains "veg"* behaves exactly as it would in a filter.
- Source fields are limited to these field types: **Text**, **Radio button**, **Select**, **Team member select**, **Time**, and **Duration**.
- Conditions are evaluated when the entry is **displayed or edited**, against the **saved** value of the source field. Because the check uses the saved value, a value entered on an *earlier* view can decide whether a field shows on a *later* view in a multi-view edit flow.
- Attach the behavior to a field in a template with the usual `[[FieldName|behaviorname]]` pattern. Leaving the conditions empty applies no conditions (the field's visibility/editability rules still apply as normal).

> **Example**  
> Create a **Radio button** field `Gender` (`Male`/`Female`) on the first view. On a later view, add a behavior `b_femaleonly` with the condition `Gender` *is* `=` `Female`, then place the target field as `[[FemaleOnlyField|b_femaleonly]]`. The field only appears when the author selected *Female* earlier.

### Workflow

1. Open **Field behaviors**.
2. Click **Add** or edit an existing behavior.
3. Set visibility and editability rules using capability checkboxes and dynamic context checks.
4. Configure required behavior where needed.
5. (Optional) Add **availability conditions** to gate the field on other fields' values.
6. Save and test with role-based accounts.

> **Warning**  
> Overly strict behavior rules can prevent legitimate submissions. Test with realistic user journeys.

---

## Pattern tags: practical reference

Patterns are placeholders that Datalynx replaces with live content.

### Field patterns

| Pattern | Result |
|---|---|
| `[[Text]]` | Shows value of the Text field |
| `[[FieldName@]]` | Shows field label/template-aware output |
| `[[FieldName:formatname]]` | Shows field value rendered with a named **Field Format** (for example, `[[Description:excerpt]]` for a truncated excerpt) |
| `##author:formatname##` | Shows entry author info via a named **Field Format** (for example, `##author:firstname##`) |
| `##ratings:formatname##` | Shows rating output via a named **Field Format** (for example, `##ratings:avg##` for average) |

> **Important Note**  
> The `:formatname` suffix references a **Field Format** you define in the **Field Formats** management area. See [User Guide — Field Formats](user_guide_field_formats.md) for the full reference.

### Entry and action patterns

| Pattern | Result |
|---|---|
| `##entryid##` | Shows current entry ID |
| `##entryidzerofill##` | Shows the entry ID padded with leading zeros (for example `0042`) |
| `##edit##` | Shows edit action (if permitted) |
| `##delete##` | Shows delete action (if permitted) |
| `##duplicate##` | Shows duplicate-entry action (if permitted) |
| `##approve##` | Shows approval action (if permitted) |
| `##export##` | Shows export action for the single entry |
| `##select##` | Shows selection checkbox for bulk actions |
| `##anchor##` | Inserts an HTML anchor for the entry (link target) |
| `##more##` | Shows a "more"/detail link to the entry's single-entry view |
| `##coursevisible##` | Shows whether the course is visible to students |
| `##comments##` | Shows the comments area for the entry |
| `##comments:add##` | Shows the add-comment control |
| `##comments:count##` | Shows the number of comments |
| `##comments:inline##` | Shows comments inline |

### Author and group patterns

These resolve against the entry's author (the user who created it) and its group.

| Pattern | Result |
|---|---|
| `##author##` | Shows the author's full name |
| `##author:firstname##` | Shows the author's first name (other user fields such as `lastname`, `email`, `username`, `idnumber`, `institution`, `department` work the same way) |
| `##author:picture##` | Shows the author's profile picture |
| `##author:picturelarge##` | Shows the author's large profile picture |
| `##author:formatname##` | Shows author info rendered with a named **Field Format** |
| `##group:name##` | Shows the entry's group name |
| `##group:id##` | Shows the entry's group ID |
| `##group:picture##` | Shows the group picture |
| `##group:picturelarge##` | Shows the large group picture |
| `##group:edit##` | Shows the group edit control (if permitted) |

### Rating patterns

Available when ratings are enabled for the activity.

| Pattern | Result |
|---|---|
| `##ratings:rate##` | Shows the rating input control |
| `##ratings:view##` / `##ratings:viewinline##` | Shows the rating breakdown |
| `##ratings:avg##` / `##ratings:avgstar##` / `##ratings:avgbar##` | Shows the average rating (number, stars, or bar) |
| `##ratings:count##` | Shows the number of ratings |
| `##ratings:sum##` / `##ratings:min##` / `##ratings:max##` | Shows the sum / minimum / maximum rating |
| `##ratings:formatname##` | Shows rating output rendered with a named **Field Format** |

### View navigation and filter patterns

| Pattern | Result |
|---|---|
| `##viewsmenu##` | View switcher menu |
| `##filtersmenu##` | Filter menu |
| `##quicksearch##` | Quick search box |
| `##quickperpage##` | Per-page selector |
| `##customfilter:NAME##` | A specific saved custom filter, by name |
| `##pagingbar##` | Pagination bar |
| `##numentriestotal##` | Total number of entries matching the filter |
| `##numentriesdisplayed##` | Number of entries shown on the current page |
| `##addnewentry##` / `##addnewentries##` | "Add new entry" link(s) (if permitted) |
| `##entries##` | Main entries container |

> **Important Note on Tag Placement**  
> View-level navigation and filter patterns (like `##viewsmenu##`, `##filtersmenu##`, `##quicksearch##`, `##quickperpage##`, `##pagingbar##`, and `##entries##`) are designed for use **only in the View template**. To prevent configuration errors, these patterns are explicitly excluded from the Entry template editor's general tag selection menu.

### View link patterns (`##viewlink##`, `##viewsesslink##`, `##viewurl##`)

These patterns build links and URLs to **other views** of the same Datalynx activity. They are the recommended way to wire navigation buttons (for example "Edit", "Review", "Add new entry") into entry cards and view templates.

| Pattern | Result |
|---|---|
| `##viewurl##` | URL of the **current** view |
| `##viewurl:VIEWNAME##` | URL of the named view (no link markup, just the URL) |
| `##viewcontent:VIEWNAME##` | Renders the content of the named view inline |
| `##viewlink:VIEWNAME;LINKTEXT;URLQUERY;CSSCLASS##` | A clickable link to the named view |
| `##viewsesslink:VIEWNAME;LINKTEXT;URLQUERY;CSSCLASS##` | Like `##viewlink##`, but also adds the **session key** (`sesskey`) |
| `##viewsesslink:VIEWNAME;LINKTEXT;URLQUERY;CSSCLASS;ifeditable##` | Like above, but only shown while the entry can still be edited in the target view (see below) |

**When to use `##viewsesslink##` vs `##viewlink##`**

Use `##viewsesslink##` whenever the link triggers an **action** that changes data — creating an entry (`new=1`) or editing one (`editentries=...`). These actions require a valid session key, which `##viewsesslink##` adds automatically. Use plain `##viewlink##` for read-only navigation.

**The parts (separated by `;`)**

1. **VIEWNAME** — the exact name of the target view.
2. **LINKTEXT** — the visible link text. It may contain HTML (for example a Font Awesome icon: `<i class="fa fa-pencil"></i> Edit`).
3. **URLQUERY** — extra URL parameters (see below). Leave empty if not needed.
4. **CSSCLASS** — CSS classes applied to the link (for example `btn btn-primary btn-sm`).
5. **FLAGS** *(optional)* — `ifeditable`: show the link only if the target view still has something to edit (see below). Omit the part, including its `;`, for a link that is always shown.

**URL query parameters**

Separate several parameters with a **pipe character (`|`)**. The query may contain entry tags such as `##entryid##`, which are resolved for the current entry. Common parameters:

- `new=1` — open the target view in "create new entry" mode.
- `editentries=##entryid##` — open the target view editing the current entry.
- `filter=FILTERID` — apply a specific filter on the target view. This is the **numeric filter id** (not the filter name), for example `filter=12`. Use `filter=-1` for the user's own filter.

Examples:

```text
new=1
filter=12|editentries=##entryid##
```

> **Important Note**  
> The link is built to the target view using only its identifying parameters. The **current** page's filter, search, and paging state is **not** carried over. If you want the target view to apply a particular filter, add it explicitly in the URL query (for example `filter=12`).

> **Tip — finding the filter id**  
> Open the filter in the activity's **Filters** management area; the numeric id appears in the page URL (the `filter` / `fid` parameter). That number is what you put after `filter=`.

**Edit links that disappear when nothing can be edited (`ifeditable`)**

An "Edit" button in a list view (for example *My applications*) usually points to an edit view with `editentries=##entryid##`. After final submission most fields are locked, so the button would lead to a form without editable fields. With the `ifeditable` flag the link is only shown for an entry if the **target view contains at least one field that the current user can edit in this entry**. Datalynx uses the same rules as the edit form:

- the field behavior (*editable by*, *visible to*) and its **conditions**,
- the **final submission** lock and the behavior's *editable after final* option (or the capability *mod/datalynx:editfinalsubmission*),
- **lock after save** of single-choice fields.

Inline author profile fields (`##author:PROFILEFIELD##`) count as editable as well until the entry reaches final submission (then the entry is locked for them, too), and so does `##author:edit##` (managers). Action tags such as `##status##`, `##status:draft##`, `##edit##` or `##submit##` do not count.

Only the target view of the link is checked. In a multi-step form, point the link to a step whose fields use the same behavior as the other steps.

In the tag dialog, tick **Only show if the entry can still be edited there**.

```text
##viewsesslink:Step 1 – Application type;Edit;editentries=##entryid##|eids=##entryid##;btn btn-primary;ifeditable##
```

> **Note**  
> Hiding the link only improves the user interface. The edit form itself still enforces which fields are editable.

**View links in the Moodle App**

In the Moodle App, view links become app buttons and open inside the app; see
[Links between views](user_guide_moodle_app.md#links-between-views). Links whose URL query uses only
`new=1`, `editentries=##entryid##`, `eids=…` and `filter=…` stay in the app. Other parameters
(for example `delete=` or `pdfexportentry=`) open the web page in the browser.

**Full examples**

```text
##viewsesslink:Schritt 1 – Antragstyp und Sektion;<i class="fa fa-pencil me-2"></i>Bearbeiten;editentries=##entryid##;btn btn-outline-primary btn-sm##
##viewsesslink:Schritt 1 – Antragstyp und Sektion;<i class="fa fa-plus me-2"></i>Neuen Antrag stellen;new=1;btn btn-primary btn-lg##
##viewlink:Overview;Back to overview;;btn btn-link##
```

> **Tip**  
> In the TinyMCE editor you can insert and configure these tags through the tag dialog instead of typing them by hand. The dialog's **URL query** field accepts the same `|`-separated syntax shown above.


### PDF of an entry (`##pdfdownload##`)

`##pdfdownload:PDFVIEWNAME;LINKTEXT;CSSCLASS##` in an entry template links the entry to its PDF:
the named view must be a **PDF view** the user can see, and the link appears only for entries that
view holds (its filter applies — e.g. only submitted entries). LINKTEXT and CSSCLASS are optional
(default "Download", a small outline button). The PDF view decides layout and file name; field
tags work in its document name, e.g. `Ticket_##entryid##_##author:lastname##`.

### Bulk operation patterns

| Pattern | Result |
|---|---|
| `##multiedit##` | Bulk edit action |
| `##multidelete##` | Bulk delete action |
| `##multiapprove##` | Bulk approve action |
| `##multiduplicate##` | Bulk duplicate action |
| `##multiexport##` | Bulk export action |
| `##multiimport##` | Bulk import action |
| `##selectallnone##` | Select all/none control |

> **Tip**  
> Each bulk action also has an icon-only variant — append `:icon` (for example `##multiedit:icon##`, `##multidelete:icon##`, `##multiapprove:icon##`, `##multiduplicate:icon##`, `##multiexport:icon##`) to render a compact icon button instead of a text button.

### Notification/email patterns

| Pattern | Result |
|---|---|
| `##notificationentryurl##` | Link URL to relevant entry |
| `##notificationentrylink##` | Clickable entry link |
| `##notificationdatalynxurl##` | Link URL to activity |
| `##notificationdatalynxlink##` | Clickable activity link |

---

## Scenario-based pattern example (Booking workflow)

Template idea for teacher review cards:

1. Header with request title: `[[Text]]`
2. Operational actions: `##edit## | ##approve##`
3. Discussion area: `##comments##`
4. Navigation: `##viewsmenu##`

Result for users:

- Teachers can open and process requests quickly.
- Managers can navigate between overview/review/control views.
- Students see only role-allowed content and actions.

---

## Integrating CSS in Datalynx views

Custom CSS can improve readability and visual consistency across views.

### CSS workflow

1. Open the relevant view/template area.
2. Locate custom style settings (for example, activity/view style section).
3. Add styles for cards, labels, spacing, and status highlighting.
4. Save and test in student and teacher roles.

### CSS recommendations

| Goal | Recommendation |
|---|---|
| Readability | Use clear spacing and line-height |
| Status clarity | Use consistent color coding for states |
| Mobile support | Avoid fixed-width blocks for core content; see [Moodle App](user_guide_moodle_app.md) for how entries look in the app |
| Reuse | Keep one small style system for all views |

---

## Integrating JavaScript in Datalynx views

JavaScript can add interaction enhancements to advanced templates.

### JavaScript workflow

1. Open view/activity custom script settings.
2. Add small, focused behavior only (for example, toggles, helper interactions).
3. Save and test in all target roles.
4. Confirm no conflict with core Moodle navigation/forms.

### JavaScript safety checklist

1. Keep scripts minimal and task-specific.
2. Avoid hidden automatic actions users do not expect.
3. Test with real entry volumes.
4. Re-test after major Moodle/plugin upgrades.

> **Pro-Tip**  
> Prefer better template structure and CSS first. Add JavaScript only when it clearly improves usability.

---

## Final quality checklist for advanced customization

1. Patterns render correctly in all role-specific views.
2. Field behaviors do not block valid submissions.
3. Tools are documented for your teaching team.
4. CSS remains readable across devices.
5. JavaScript enhancements are optional, stable, and tested.

---

## Next

- [Documentation home](README.md)
- [User Guide — Field Formats](user_guide_field_formats.md)
- [User Guide — Views](user_guide_views.md)
- [User Guide — Permissions](user_guide_permissions.md)
