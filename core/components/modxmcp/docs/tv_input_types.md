# TV fields — choose the right input type

A TV is a custom field on resources. Create one with `modx_create {kind: "tv", fields: …}`.
Use `modx_invoke {kind: "tv", op: "list_input_types"}` for core types, their uses and
requirements, plus custom types registered by installed add-ons.
`modx_invoke {kind: "tv", op: "suggest_type", args: {description: "…"}}` ranks input types
from an English or Russian description. Neither operation takes an object id or name.

The recommendation's `create_skeleton` gives a `modx_create` call. Replace the placeholders
in its arguments before using it. Consult `modx_describe {kind: "tv"}` for supported fields.
For an image or file TV, add `relations.media_sources` to assign a media source per context.

## Pick by task

| Editor input | `fields.type` | Setup |
|---|---|---|
| Short title, label, CSS class | `text` | — |
| Plain paragraphs | `textarea`, `textareamini` | — |
| Formatted content | `richtext` | WYSIWYG editor |
| Raw HTML/code | `rawtext`, `rawtextarea` | — |
| Numeric value | `number` | Optional `input_properties.minValue` and `maxValue` |
| Date/time | `date` | Optional `input_properties.minDateValue` and `maxDateValue` in the manager's date format |
| Email or web link | `email`, `url` | — |
| On/off options | `checkbox` | `elements` for multiple options |
| One choice | `listbox`, `radio` | `elements` |
| Several choices | `listbox-multiple` | `elements` |
| Image or file | `image`, `file` | Assign a source with `relations.media_sources` |
| Another resource id | `resourcelist` | Optional `input_properties.parents` limits the picker |
| Tags | `tag`, `autotag` | — |
| Repeating structured rows | `migx` | Installed add-on and its configuration |
| Color | `colorpicker` | Installed add-on and its configuration |
| Hidden value | `hidden` | — |

## Create and attach

Use `fields.name` (required), `caption`, `description`, `category`, `type`, `elements` and
`default_text`. Set template links with `relations.templates`.

```json
{"kind":"tv","fields":{"name":"badge","caption":"Badge","type":"listbox",
"elements":"None==||New==new||Sale==sale","default_text":""},"relations":{"templates":[1]}}
```

Pass this to `modx_create`. Option labels and values are separated by `==`, choices by `||`.
MODX `@` bindings in `elements` are supported, for example
`@SELECT pagetitle, id FROM modx_site_content WHERE parent=5`.

To attach an existing TV, call
`modx_update {kind: "tv", id: 12, relations: {templates: [1, 2]}}`.
This replaces the template links; a TV appears only on resources using an attached template.

## Set widget and output options

Use `fields.input_properties` for input widget options and `fields.output_properties` for
options of the output type selected by `fields.display`. Read the current maps with
`modx_get` before updating them. A nonempty map replaces the corresponding map, so
include any existing options you want to keep. Omitting the field or sending an empty
map leaves its current options in place on update.

Set number bounds on a number TV with
`modx_update {kind: "tv", id: 12, fields: {input_properties: {minValue: 0, maxValue: 100}}}`.

A `resourcelist` TV stores a resource id. To limit the picker to descendants of resource
5, pass `fields: {type: "resourcelist", input_properties: {parents: "5"}}`.

## Assign media sources

Find source IDs with `modx_list {kind: "media_source"}`. This `modx_create` example assigns
source 2 in the `web` context and sets the alternative text for an image TV.

```json
{
  "kind": "tv",
  "fields": {
    "name": "thumbnail",
    "type": "image",
    "display": "image",
    "output_properties": {"alttext": "Thumbnail"}
  },
  "relations": {"templates": [1], "media_sources": {"web": 2}}
}
```

To change an existing TV, pass `relations.media_sources` to `modx_update` with the context
keys and source IDs to update. For example, `{"web": 2, "shop": null}` sets source 2 for
`web` and removes the assignment for `shop`, which falls back to the default source.
Omitted contexts keep their assignments.

## Custom types and verification

Custom types such as `migx`, `migxdb` and `colorpicker` require the add-on that supplies
their widget. Use the `custom` result of `list_input_types` to see which types the site
reports. Set add-on options through `fields.input_properties`. For example, a MIGX TV can
reference an existing configuration with `{"configs": "gallery"}`. Consult the
`migx` help topic for more options.

After creation, `modx_get {kind: "tv", id: …}` shows the option maps, template links and
media-source assignments. Check the resource edit form, or
`modx_get {kind: "resource", id: …}` and its `relations.tvs` for values.
