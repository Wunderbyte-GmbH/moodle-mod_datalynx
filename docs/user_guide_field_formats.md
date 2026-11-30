# Datalynx User Guide — Field Formats

## What are Field Formats?

**Field Formats** are named, reusable display configurations you can attach to individual field tags inside your view templates.

Instead of hardcoding rendering options directly into a template tag (such as `##author:firstname##`), you define a named format once — for example `"firstname"` on the **Entryauthor** field — and then reference it in any template using the `:formatname` suffix syntax:

```
##author:firstname##          ← entryauthor with format named "firstname"
[[ProjectTitle:short]]        ← text field with format named "short"
##ratings:avg##               ← rating field with format named "avg"
```

This allows you to:

- **Reuse** the same rendering rule across multiple views without repeating configuration.
- **Name** display variants clearly (for example `firstname`, `fullname`, `short`, `avg`).
- **Centrally manage** how fields are displayed, without editing every template individually.

> **Important Note**  
> Field Formats replace the old pattern of hardcoding format options directly in template tags. The old approach (for example, `##author:firstname##` relying on an internal field-type mapping) is now handled entirely through the Field Formats API and the **Field Formats** management tab.

---

## Open the Field Formats area

1. Open your Datalynx activity.
2. Go to the Datalynx management menu.
3. Click **Field Formats**.
4. The index page lists all formats defined for this Datalynx instance, grouped by field type.

---

## Adding a Field Format

1. On the **Field Formats** index page, find the **Add field format** dropdown.
2. Select the field type you want to configure a format for (for example, "Entryauthor", "Time", "Number").
3. Enter a short **alphanumeric name** for this format (for example, `firstname`, `short`, `avg`).
   - Names must be alphanumeric only (letters and digits, no spaces or special characters).
   - The name is case-sensitive and must be unique within the Datalynx instance.
4. Fill in the format-specific options (see field-by-field reference below).
5. Click **Save changes**.

> **Warning**  
> The format name is part of the template tag syntax. Renaming a format after it has been placed in templates will break those tags. Agree on names before deploying to live activities.

---

## Referencing a Field Format in Templates

Once a format is defined, reference it in any view template using the colon suffix:

| Tag style | Syntax | Example |
|---|---|---|
| Special field (system) | `##fieldname:formatname##` | `##author:firstname##` |
| Regular field | `[[FieldName:formatname]]` | `[[ProjectTitle:short]]` |

The colon and format name are appended directly to the field tag with no spaces.

> **Pro-Tip**  
> The **Field Formats** tab provides a usage hint directly on the index page:  
> *"After creating a format, reference it in the template by appending :formatname to the field tag, e.g. `##author:myformat##` or `[[fieldname:myformat]]`."*

---

## Field-by-field format options

Each field type defines its own set of format options. Below is a complete reference for all supported types.

### Entry Author (`entryauthor`)

Displays information about the user who created the entry.

| Option value | What it renders |
|---|---|
| `name` | Full name (first + last) |
| `firstname` | First name only |
| `lastname` | Last name only |
| `username` | Moodle username |
| `id` | User ID (numeric) |
| `idnumber` | User ID number (institutional) |
| `email` | Email address |
| `institution` | Institution profile field |
| `department` | Department profile field |
| `picture` | Profile picture (small) |
| `picturelarge` | Profile picture (large) |
| `badges` | User badges |
| `edit` | **Author selector** — in edit mode, lets a user with `mod/datalynx:manageentries` reassign the entry to a different author (a user dropdown); otherwise falls back to the linked author name |
| *(custom profile field shortname)* | Displays — and optionally **inline-edits** — any custom user profile field with an alphanumeric shortname (see *Inline editing of custom profile fields* below) |

**Example tags:** `##author:firstname##`, `##author:email##`, `##author:idnumber##`

> **Important — the `edit` option is not a default**  
> `##author:edit##` is **no longer a built-in tag**. To use it you must explicitly create an
> Entryauthor field format with the option set to `edit` (you can name the format `edit`). Without a
> matching format the tag renders nothing.

#### Inline editing of custom profile fields

When the **option** is a *custom user profile field shortname* (not one of the built-in options above),
two extra settings become available. These turn the entry author's profile field into an inline-editable
widget — this is the feature that previously lived in the separate **User Info** field type (see below).

| Setting | What it does |
|---|---|
| **Editable** (`editable`) | Renders an inline edit widget for the author's profile field. The submitted value is saved to the **user's profile** (via `profile_save_data`), *not* to Datalynx entry content. Editing is gated by Moodle's `moodle/user:editprofile` (or `moodle/user:editownprofile`) capability. |
| **Mandatory** (`mandatory`) | Requires a non-empty value when editing inline. Only available when **Editable** is ticked. |

The widget type follows the targeted profile field's type — text input, dropdown menu, checkbox, or date
selector. When **Editable** is off, the format displays the profile field value read-only.

---

### Entry Time (`entrytime`)

Controls the display format of an entry timestamp.

| Setting | What it configures |
|---|---|
| **Date format** | A PHP `date()` format string, for example `d.m.Y` or `Y-m-d H:i` |

The `entrytime` format applies to three built-in timestamp tags:

| Tag | Shows |
|---|---|
| `[[timecreated]]` | When the entry was created |
| `[[timemodified]]` | When the entry was last modified |
| `[[timesubmitted]]` | **Time of final submission** — set when the entry reaches *Final submission* status, and cleared if it is moved back from that status |

**Example:** Create a format named `short` with date format `d.m.Y`, then use `##timecreated:short##`, `##timemodified:short##`, or `##timesubmitted:short##`.

> **Pro-Tip**  
> `[[timesubmitted]]` is empty until an entry is finally submitted, which makes it a clean way to show — or filter by — only entries that have actually been handed in.

---

### Status (`status`)

The status field holds the submission status of an entry: **Draft** or **Final submission**. A status format decides how `##status:<format name>##` works in a form.

| Setting | What it configures |
|---|---|
| **Display in forms** | **Switch**: the draft / final submission switch, the same as `##status##`. **Hidden: save as draft**: nothing is shown, and saving the form saves the entry as draft. **Hidden: save as final submission**: nothing is shown, and saving the form submits the entry finally. |
| **Checkboxes required for the final submission** | Checkbox fields that must be checked **and saved** before the entry can be submitted finally with this format. Not offered for *Hidden: save as draft*. See *Requiring a completed step before the final submission* below. |
| **Message when a checkbox is not checked** | Shown at the status when the final submission is refused. Multilang tags work. Empty: a standard message names the unchecked checkboxes. |

`##status:draft##` and `##status:final##` are **built-in tags**, not field formats: they work as soon as you put them into a template, they do not appear in the list under **Field Formats**, and they have no settings. A field format you create with the name `draft` or `final` takes their place.

| Tag | In a form | In display mode |
|---|---|---|
| `##status##` | The draft / final submission switch | The status ("Draft", "Final submission") |
| `##status:draft##` | Nothing visible; the entry is saved as draft | Nothing |
| `##status:final##` | Nothing visible; the entry is submitted finally | Nothing |

What the hidden formats save is decided by the view, not by the browser: a changed form value cannot submit an entry or turn it into a draft. A final submission is never turned back into a draft by a form, also not for users with `mod/datalynx:editfinalsubmission`.

**When to use which:**

- Your entries do not need a submission at all, e.g. a catalogue or a glossary: use no status tag. Entries then have no status and are shown to everybody who may view entries.
- Entries are written first and handed in later, e.g. applications: put `##status:draft##` into the **first form** of a new entry, so the entry is a draft from its first save. Others see it only after its final submission (see *Drafts and final submissions* in the permissions guide).
- The user should decide when to hand in: put `##status##` (the switch) into the last form.
- Saving the last form is the submission, e.g. a "Submit application" step: put `##status:final##` into it instead.

**Example: an application in three steps**

| View | Entry template contains | Effect |
|---|---|---|
| Step 1 – Applicant | `[[Name]] [[Email]] ##status:draft##` | A new application is a draft from its first save |
| Step 2 – Details | `[[Project]] [[Budget]]` | No status tag: the status stays as it is |
| Step 3 – Summary | `[[Project]] [[Budget]] ##status##` | The applicant submits with the switch |
| Review | `[[Name]] [[Project]] ##status##` | Shows "Final submission" |

> **Warning**  
> Without a status tag in the first form, a new entry has no status ("Not set") until it is saved in a form with a status tag. Others can see such an entry, unlike a draft. Put `##status:draft##` into the first form whenever entries should stay private until they are handed in.

#### Requiring a completed step before the final submission

Required fields are checked only in the view in which they are edited. Anyone who may edit their draft can open the last step in edit mode directly (for example with `editentries=<id>` in the address) and submit it without having saved the earlier steps.

To prevent this, put a **required checkbox** into an earlier step, for example "I confirm that my details are complete", made required with a behavior. That step can only be saved with all of its required fields filled, so a saved tick shows that the step was completed. Then let the status format check that tick:

1. Under **Field Formats**, add a format of type **Status**, e.g. named `submission`.
2. Set **Display in forms** to *Switch* (or *Hidden: save as final submission*).
3. Select the checkbox under **Checkboxes required for the final submission** and, if you like, write a message such as `Please save step 3 completely first.`
4. Use `##status:submission##` instead of `##status##` in the last step.

| Situation | Result |
|---|---|
| Saving as draft | Always possible |
| Final submission, the checkbox is not checked and saved | Refused with the message; the entry stays a draft, nothing is saved and no notification is sent |
| Final submission, the checkbox was saved checked in the earlier step | Submitted |
| The entry is already final, e.g. an admin saves it again | Not checked again |

Only the **stored** value counts. A tick sent together with the submission does not, so the check is meant for checkboxes in **other views**. For a checkbox in the same view as the status, simply make it required with a behavior. Showing the checkbox read-only in the last step is fine.

The built-in tags `##status##`, `##status:draft##` and `##status:final##` check nothing.

**Example: the application in three steps with a confirmation**

| View | Entry template contains |
|---|---|
| Step 1 – Applicant | `[[Name]] [[Email]] ##status:draft##` |
| Step 2 – Details | `[[Project]] [[Budget]] [[confirmed\|b_required]]` |
| Step 3 – Summary | `[[Project]] [[Budget]] [[confirmed]] ##status:submission##` (format `submission`: switch, requires `confirmed`) |

---

### Number (`number`)

Controls decimal precision in views, and optionally turns the entry-form input into a slider.

| Setting | What it configures |
|---|---|
| **Decimal places** | Number of decimal digits to display (integer). Display mode only. |
| **Input in edit mode** | *Number input* (the standard text box) or *Slider*. Edit mode only. |

**Example:** Create a format named `2dec` with 2 decimal places, then use `[[Budget:2dec]]`.

> **Legacy migration note:** The old syntax `[[FieldName:2]]` (a plain numeric suffix) is automatically migrated to a format with `decimals = 2`.

#### Slider input

Choosing **Slider** replaces the number box on the entry form with a slider plus a live value
readout. Views are unaffected — the value is still printed as a plain number with the decimal places
configured above. Users without JavaScript keep the normal number box, and the value is stored and
validated exactly as before.

| Setting | What it configures |
|---|---|
| **Start value** | Value at the left end of the track. Always selectable. |
| **End value** | Upper limit at the right end of the track. |
| **Scale** | Which values the slider can be set to (see below). |
| **Step size** | Distance between two positions on the *Linear* scale — for example `1`, `5` or `0.5`. Ignored by the other scales. |
| **Unit** | Text appended to the readout, for example `" km"`. Display aid only; the stored value stays a plain number. |
| **Show start and end labels** | Prints the first and last value under the ends of the track. |

The slider always snaps to one of the generated values:

| Scale | Values for start `0`, end `50` |
|---|---|
| **Linear** (step `1`) | `0, 1, 2, 3, … 50` |
| **Linear** (step `5`) | `0, 5, 10, … 50` |
| **Fibonacci** | `0, 1, 2, 3, 5, 8, 13, 21, 34` |
| **1-2-5 series** | `0, 1, 2, 5, 10, 20, 50` |

The non-linear scales are for values where small differences matter but large ones are estimates —
a detour of 2 km versus 3 km is a real decision, 34 km versus 35 km is not.

> **Note on the end value**  
> On the Fibonacci and 1-2-5 scales, **End value** is an upper limit, not necessarily a selectable
> value: the highest position is the last member of the sequence that does not exceed it. `0…50` on
> the Fibonacci scale therefore ends at `34`.

> **Note on empty entries**  
> A slider always has a position, so opening the entry form on a field with no value yet puts the
> value at the start of the scale. If you need "no value at all" to be distinguishable from the
> lowest value, keep the number input.

**Example:** Create a format named `detour` with input type *Slider*, start `0`, end `50`, scale
*Linear*, step `1`, unit `" km"` and start/end labels on. Then use `[[Detour:detour]]` in your entry
form template.

---

### Text (`text`)

Controls truncation for short text field output.

| Setting | What it configures |
|---|---|
| **Truncate length** | Maximum number of characters to display |

**Example:** Create a format named `excerpt` with truncate length `100`, then use `[[Description:excerpt]]`.

> **Legacy migration note:** The old syntax `[[FieldName:80]]` (a plain numeric suffix) is automatically migrated to a format with `maxlength = 80`.

---

### Text Area (`textarea`)

Same truncation control as the Text field.

| Setting | What it configures |
|---|---|
| **Truncate length** | Maximum number of characters to display |

---

### Select (`select`)

Controls how a single-select option field is rendered **in views (display mode) only**. The entry
form always shows a dropdown of the field's options — no format can change that.

The choices refer to the options defined on the field itself (*Manage → Fields → your field →
Options*, one per line). Each option has a position — `1` for the first line, `2` for the second —
and that position is what an entry stores. The examples below assume the options *Draft*, *In
review*, *Approved* and an entry where *In review* is selected:

| Display format | What it renders | Example output |
|---|---|---|
| **Label only** | The label of the selected option | `In review` |
| **Key-value pairs** | Every option in order, each prefixed with `1` when selected and `0` when not, comma separated. For exports, and for CSS/JS that needs to know the options that were *not* chosen. | `0 Draft,1 In review,0 Approved` |
| **Key/index** | Only the stored position, without the label. Empty when nothing is selected. | `2` |

> **Warning**  
> The position is stored, not the label. Reordering or renaming the options later leaves existing
> entries pointing at the same number — and therefore at a different meaning.

---

### Multi-select (`multiselect`)

Controls the rendering mode for multiple-selection option fields.

| Setting | What it configures |
|---|---|
| **Output mode** | How the selected option values are rendered |

---

### Radio Button (`radiobutton`)

Controls how a radio button field is rendered **in views (display mode) only**, set via the
**Display format** option. The entry form always shows a group of radio buttons — no format can
change that, and the stepper in particular is never clickable.

As with Select, the choices refer to the options defined on the field itself (*Manage → Fields →
your field → Options*, one per line), and an entry stores an option's *position*, not its label. The
examples assume the options *Draft*, *In review*, *Approved* with *In review* selected:

| Display format | What it renders | Example output |
|---|---|---|
| **Label only** | The label of the selected option | `In review` |
| **Key-value pairs** | Every option in order, each prefixed with `1` when selected and `0` when not, comma separated | `0 Draft,1 In review,0 Approved` |
| **Key/index** | Only the stored position, without the label. Empty when nothing is selected. | `2` |
| **Stepper progress** | A horizontal row of steps, one per option, with every step up to and including the selection marked completed | *Draft* ✔ → *In review* ✔ → *Approved* ○ |

Unlike the other three, **Stepper progress** also renders when the entry has no value yet — with no
step completed.

When **Stepper progress** is selected, an extra setting appears:

| Setting | What it configures |
|---|---|
| **Stepper icons** | An optional comma-separated list of FontAwesome icon classes (for example `shopping-cart, cogs, medal, car, home`) shown inside each step’s circle, one per option in the order the options are defined. Leave empty to show step numbers instead. |

> **Warning**  
> The position is stored, not the label. Reordering or renaming the options later leaves existing
> entries pointing at the same number — and therefore at a different meaning.

> **Pro-Tip**  
> The stepper turns a status-like radio field (for example *Draft → In review → Approved*) into a clear visual progress indicator in your views.

The stepper is an ordered list named “Progress” (plus the field description, if it has one). Screen readers hear each step with its state (“completed”, “current step”, “not yet reached”), so the progress does not depend on colour. Do not put the stepper tag inside a heading (`<h4>[[status:stepper]] …</h4>`): the whole list would then be read as one heading. Place it in its own `<div>` next to the heading instead.

---

### Rating (`rating`)

Controls what aspect of a rating is shown.

| Option value | What it renders |
|---|---|
| `rate` | Rating widget (interactive) |
| `view` | View link |
| `viewurl` | View URL (raw link text) |
| `viewinline` | Inline ratings table |
| `count` | Number of ratings submitted |
| `avg` | Average value (text) |
| `avgbar` | Average as a progress bar |
| `avgstar` | Average as star icons |
| `max` | Maximum rating |
| `min` | Minimum rating |
| `sum` | Sum of all ratings |

**Example:** Create a format named `avg` with option `avg`, then use `##ratings:avg##`.

---

### Time (`time`)

Controls the date/time display format for time-type fields.

| Setting | What it configures |
|---|---|
| **Date format** | A PHP `date()` format string, for example `d.m.Y H:i` or `Y-m-d` |

---

### URL (`url`)

Controls the rendering of URL fields.

| Setting | What it configures |
|---|---|
| **Output mode** | How the URL is rendered (for example, as a hyperlink, as a raw URL string, or as a truncated excerpt) |

---

### User Info — replaced by Entry Author formats

The standalone **User Info (`userinfo`)** field type has been **removed**. Its job — displaying and
inline-editing a custom user profile field of the entry author — is now handled entirely by an
**Entry Author** field format:

1. Add an **Entryauthor** field format and set its **option** to the custom profile field's shortname.
2. Tick **Editable** (and optionally **Mandatory**) to allow inline editing of that profile field.
3. Reference it in templates as `##author:{formatname}##`.

See *Inline editing of custom profile fields* under [Entry Author](#entry-author-entryauthor) above.

> **Automatic migration**  
> Existing activities are converted automatically on upgrade: legacy `userinfo` fields become Entryauthor
> field formats, and their `##userinfo:xyz##` template tags are rewritten to `##author:xyz##` with the
> editable/mandatory settings preserved.

---

### Submit (`submit`)

Configures the appearance of the submit-button field (used with the `##submit##` tag).

| Setting | What it configures |
|---|---|
| **Button text** | Label shown on the button |
| **CSS classes** | Additional CSS classes applied to the button element |
| **Show arrow** | Whether to display an arrow icon next to the button label |

---

### Gradeitem (`gradeitem`)

Configures the rendering mode for grade item fields.

| Setting | What it configures |
|---|---|
| **Output mode** | How the grade is rendered (for example, raw value, letter grade, or percentage) |

---

### Checkbox (`checkbox`)

Configures the rendering of checkbox fields.

| Setting | What it configures |
|---|---|
| **Show as excerpt** | When enabled, shows an excerpt/summary instead of the full value |

---

### Other system fields

The following field types support the Field Formats API but do not expose additional configurable options to the UI (`has_options()` returns `false`). They participate in the format system for forward compatibility but do not appear in the **Add field format** dropdown:

- **Approve** (`approve`)
- **Cancel** (`cancel`)
- **Comment** (`comment`)
- **Datalynx View** (`datalynxview`)
- **Entry** (`entry`)
- **Entry Group** (`entrygroup`)
- **Field Group** (`fieldgroup`)
- **Identifier** (`identifier`)
- **Tag** (`tag`)

---

## Deleting a Field Format

1. On the **Field Formats** index page, click **Delete** next to the format you want to remove.
2. Datalynx checks all view templates to make sure the format name is not currently referenced.
3. If the format name is found in one or more view templates (as `##fieldname:formatname##` or `[[FieldName:formatname]]`), the deletion is **blocked** with an error listing the affected views.
4. Remove the format reference from all listed views first, then retry deletion.

> **Warning**  
> You cannot delete a format while it is in use in a view template. This protects against broken rendering after deletion.

---

## Automatic migration from legacy tags

When upgrading from a version of Datalynx that used hardcoded format suffixes in templates (such as `##author:firstname##` with no format definition, or `[[Field:2]]` for numeric precision), Datalynx automatically scans all view templates and **creates the corresponding Field Format records** on your behalf.

This migration runs during the Moodle upgrade step and is transparent to administrators.

**What the migration does:**

1. Scans all view template fields for tags using the `:formatname` colon suffix syntax.
2. Identifies the field type for each detected field name.
3. Creates a Field Format record for each unique combination of field type + format name that does not yet exist.
4. Applies sensible default settings based on the detected name — for example, `firstname` becomes `option: firstname` for entryauthor; a numeric `2` becomes `decimals: 2` for number fields.

The following special field names are automatically resolved to their internal types:

| Template field name | Resolved field type |
|---|---|
| `author` | `entryauthor` |
| `group` | `entrygroup` |
| `timecreated` | `entrytime` |
| `timemodified` | `entrytime` |
| `ratings` | `rating` |
| `comments` | `comment` |

**Removed `userinfo` field migration:** In addition to the tag-suffix scan above, any legacy `userinfo`
field is converted into an Entryauthor field format that targets the same custom profile field (preserving
its editable/mandatory behavior), and its `##userinfo:...##` template tags are rewritten to `##author:...##`.

> **Pro-Tip**  
> After upgrading, visit **Field Formats** in each Datalynx activity to review the automatically created formats and adjust settings if needed.

---

## Backup and restore

Field Format definitions are included in Moodle activity backup and restore. When you restore a Datalynx activity to another course or site, all defined Field Formats are restored alongside fields, views, and entries.

---

## Scenario: Displaying entry author details in multiple formats

### Goal

Show the author's full name in one column and their institutional ID in another column of a tabular review view.

### Steps

1. Go to **Field Formats**.
2. Click **Add field format**, select **Entryauthor**.
3. Enter name `name`, set option to `name` (Full name). Click **Save changes**.
4. Click **Add field format**, select **Entryauthor** again.
5. Enter name `idnumber`, set option to `idnumber`. Click **Save changes**.
6. In the view template, insert: `##author:name##` and `##author:idnumber##` in the appropriate columns.

### Result

Each entry row shows the author's full name and institutional ID number in the correct columns, sourced from the user's Moodle profile.

---

## Scenario: Truncating long text fields in a list view

### Goal

Show only an 80-character excerpt of a long description field in a compact list view.

### Steps

1. Go to **Field Formats**.
2. Click **Add field format**, select **Text**.
3. Enter name `excerpt`, set truncate length to `80`. Click **Save changes**.
4. In the list view template, replace `[[Description]]` with `[[Description:excerpt]]`.

### Result

The list view displays a short excerpt of each entry's description instead of the full text, keeping rows compact and readable.

---

## Quality checklist

1. All format names are agreed upon before views go live.
2. Each format has been tested with a real entry to confirm correct rendering.
3. No format is deleted while it is still referenced in a template.
4. After upgrading, auto-migrated formats have been reviewed and adjusted.
5. Backup/restore has been verified in at least one staging environment.

---

## Troubleshooting

| Problem | Likely cause | What to do |
|---|---|---|
| Format tag shows as plain text | Format name in template does not match the defined format name | Check spelling and case in both the format definition and the template tag |
| Cannot delete a format | Format is still referenced in one or more view templates | Remove or update the tag in all affected views first |
| Field type not in "Add" dropdown | Field type does not expose custom options (`has_options()` = false) | These fields are not user-configurable through the UI |
| Auto-migration did not create expected formats | View templates use a non-standard field name or an unrecognized pattern | Create the format manually via the UI |
| Upgraded activity shows broken rendering | Auto-migration ran but default settings do not match the intended display | Visit Field Formats, find the affected format, and correct the option value |
| Name validation error | Format name contains spaces, hyphens, or special characters | Use only letters and digits (alphanumeric) in format names |

---

## Next steps

- [User Guide — Fields](user_guide_fields.md)
- [User Guide — Views](user_guide_views.md)
- [User Guide — Patterns, Styling, and Tools](user_guide_patterns_and_styling.md)
- [Documentation home](README.md)
