# Datalynx User Guide — Itinerary Field

## What it is

The **Itinerary** field stores a *journey*: an ordered list of two or more stops, each with a
place name and coordinates. Where the [Location field](user_guide_location_field.md)
answers "where is this?", the Itinerary field answers "where does this go, via where, and when?"

Use it for carpooling and ridesharing, excursion and field-trip planning, delivery or
collection rounds, tour and route catalogues — anything where the *path* matters and not just
a single point.

Its distinguishing feature is **corridor search**: you can ask "which journeys could take me
from A to B?" and get answers that include journeys passing *near* both places, not only those
that start and end exactly there.

> **Before you start**
> A site administrator must have configured map services once —
> see [Map Services](user_guide_map_services.md). Until then, maps and address lookup
> will not work.

---

## Add the field

1. Open your Datalynx activity → **Manage** → **Fields**.
2. **Add a field** → **Itinerary (route with stops)**.
3. Name it something users will read in the form, e.g. `Route`.
4. Configure the settings below and save.

The field settings page shows which map services the site is using, with a link to the
administration page if you have the rights to change them.

---

## Settings

| Setting | What it controls | Sensible default |
|---|---|---|
| **Maximum number of stops** | Upper limit per journey. A journey needs at least 2 | `10` |
| **Stops shown initially** | Empty rows offered on a new entry | `2` |
| **Display format** | Map and list, map only, or list only | Map and list |
| **Default zoom level** | Zoom once stops are known | Site default |
| **Default match radius (km)** | Pre-filled radius in the search form; searchers can change it | `5` |
| **Corridor width from field** | A number field holding, per entry, how far beside its route a pickup or drop-off may be (e.g. the detour a driver accepts). Search and match rules then use each journey's own width; journeys without a value use the search radius | none |
| **Location precision for others** | Exact, or approximate until matched | Approximate |
| **Country restrictions** | Overrides the site-wide country restriction for this field's address lookup | empty |

### Location precision — read this one before going live

With **Approximate until matched**, people browsing entries see stops rounded to roughly a
kilometre; exact positions appear only to the entry's author (and to site staff who can manage
entries). Matching always uses the exact coordinates on the server, so accuracy is never
sacrificed — only what is *displayed* changes.

Two points worth understanding:

- A stop describes the **journey, not the person**. It is wherever that trip passes through — a
  station, a campus, a car park. Nothing is stored on anyone's user profile, and nothing
  accumulates a picture of where a person lives across several entries.
- Even so, if participants habitually start journeys at home, a course-wide list of exact
  coordinates is more disclosure than most cohorts expect. Leave the default alone unless you
  have a reason.

### Times

**A route says where, not when.** A stop carries a place, not a date: a journey that runs every
Monday has no single date to put on one, and one entered with a date was invisible to the time
check, so it matched every route it overlapped.

When something happens belongs to a **Schedule** field beside the route, which holds either a date
or a weekday pattern and can compare the two. See the
[ridesharing example](user_guide_ridesharing.md) for how it is set up.

---

## What users see

**Filling in the form.** A numbered list of stops, each with a place box, plus one shared map.
Users can:

- type a place and pick a suggestion (or press Enter / use **Search address**, depending on the
  configured geocoding service);
- click the map to drop the next stop;
- drag a marker to move a stop — the place name is refilled automatically;
- reorder stops with the arrows, remove them with ✕, and add more with **Add a stop**.

A counter reads "2 of at most 10 stops". If a row has text typed but no place chosen, it warns
that the stop will not be saved — that row has no coordinates, so there is nothing to store or
match. Pick a suggestion or click the map to resolve it.

As soon as two stops have places, a badge appears beside the counter with the road distance and
the travel time — `195.1 km, approx. 2 h 13 min` — and the map line snakes along the actual
roads. It updates as stops are added, moved or removed.

**Reading an entry.** The stops in travel order, with distinct markers for start, intermediate
stops and destination; the road distance and travel time; a note when coordinates are shown
approximately; and a map with the route drawn along the roads.

### Where the travel time comes from

The route is worked out **once, while the journey is being filled in**, and saved with the
entry. Nothing is routed while people browse: a board of fifty rides would otherwise send fifty
requests to the routing service every time somebody opened it.

Three consequences:

- **Journeys entered before routing was configured show no travel time.** They fall back to the
  straight-line length. Editing and saving such an entry fills it in.
- **Changing the stops discards the stored route** and works out a new one. A stale route would
  be worse than none — better no travel time than a confidently wrong one.
- **Imported journeys have no travel time** either, for the same reason. CSV import carries
  stops, not routes.

If your site has **no routing service** configured, the field behaves exactly as it did before
routing existed: straight-line distance, and a straight line between stops on the map. See
[Map Services](user_guide_map_services.md) for the setting, which is an administrator's job.

> **Route matching does not use routing.** It compares stops, not road geometry — so it works
> the same whether or not a routing service is configured.

---

## Using the field in a view

Reference it in a view template like any other field:

```
[[Route]]
```

An entry with no journey renders "No journey entered", so you can safely put the tag in a
Grid card without checking first.

---

## Searching along a route

There are two places to search from, and they serve different people:

| Where | Who uses it | How to set it up |
|---|---|---|
| **Custom filter** (a search form on the view) | Everyone browsing | **Manage → Custom Filters**, tick the Itinerary field under **User defined fields** |
| **View filter** (a saved search) | You, when you want a fixed view | **Manage → View Filters**, add a search condition on the field |

Either way the form offers **Travelling from**, **Travelling to** and **Within (km)**, with the
same address lookup as the entry form. An address typed without picking a suggestion is looked
up when the search is sent, on the web as in the Moodle App; an address the lookup does not find
leaves its end out, and the search then has one end only (see below).

> **A search view with a fixed filter.** A custom filter only narrows the filter of its view, also
> where the view forces that filter (for example "offers only"): the search can never list more
> than the view itself. Choices the view's filter already makes are shown fixed in the form. See
> *Custom filters and the view's filter* in the views guide.

The match rule, stated precisely:

> A journey matches when a point of its route is within the radius of **Travelling from**,
> **and a later point of the same route** is within the radius of **Travelling to**.

The points are the stops and points about every 2 km along the route between them: along the
road route when a routing service is configured, else along the straight lines between the stops.
So the radius is a corridor around the whole route, not a circle around each stop. With
**Corridor width from field** set, the radius is each journey's own value (the driver's detour)
instead of the searched one.

Two consequences worth knowing, because they surprise people:

- **It is directional.** A journey Vienna → Graz matches a search Vienna → Graz, and does *not*
  match a search Graz → Vienna. That is deliberate: the drop-off has to come after the pickup
  along the route, or you would be offered rides going the wrong way.
- **It finds journeys you would otherwise miss.** Searching Baden → Wiener Neustadt matches a
  journey Vienna → Graz: both places lie beside its route, and Wiener Neustadt comes after Baden.
  Plain start-and-destination matching would have missed it, and that case — a passenger living
  along the way — is most of the value of carpooling. No intermediate stops are needed for it.
- **A search with one end only keeps the direction.** "Departing from Graz" does not find a
  journey that ends in Graz: the journey has to travel on beyond the radius.

---

## Notes for administrators

The field stores the journey as one row in `datalynx_contents` (the stops as JSON, plus a
cached bounding box, straight-line length and — when a routing service is
configured — the road distance, travel time and route geometry). Alongside it, a derived table
`datalynx_waypoints` holds one indexed numeric row per stop, used purely to make matching fast.

Nothing authoritative lives in that table — it is rebuilt from the entries — so if you ever
suspect it has drifted, rebuilding is safe and loses nothing.

---

## Next steps

- [User Guide — Ridesharing Example](user_guide_ridesharing.md) — a complete build using this field.
- [User Guide — Views](user_guide_views.md) — presenting entries.
- [User Guide — Managing Entries](user_guide_managing_entries.md) — filters and saved searches.
