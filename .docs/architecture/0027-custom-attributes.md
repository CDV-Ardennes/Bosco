# 0027. Custom attributes

- Status: Accepted
- Date: 2026-12-15
- Amended: 2026-12-15 (import of attribute values from a CSV file, issue #54)

## Context

Issue #52 asks for data that depends on the kind of equipment. The engine of a
motor boat has a brand, a model, a serial number, and the references of its oil
filter, fuel filter, spark plugs and service kit. The CVVFCM keeps this engine
card in a spreadsheet. The equipment has a few fixed fields only, and its notes
are free text, which can't be searched or read by field.

A category declares its attributes, with a type. Each equipment of the category
fills the values. A unit of a pooled equipment can replace them. Renaming or
reordering an attribute keeps the values. Removing an attribute or changing its
type changes the values of every equipment of the category. ADR 0004 says that
an aggregate never changes another aggregate.

## Decision

### Definitions on the category

- `Category::$attributes` is an ordered list of `AttributeDefinition` value
  objects: an `AttributeId`, a name (required, trimmed, 100 characters at most)
  and an `AttributeType`. The names are unique in the category, without regard
  to case: `Category::defineAttributes()` refuses a duplicate, and the category
  form shows the error on the row.
- The list is a `jsonb` column, `category.attributes`, with the Doctrine type
  `attribute_definitions`. A child table was not needed: the list is small, it
  is always read with the category, and the audit log of ADR 0013 records its
  changes as one column with no extra code.
- `defineAttributes()` replaces the whole list and returns an
  `AttributeChange`: the ids of the removed attributes, and the old and new
  type of the retyped ones. A rename or a new order changes no value.

### Types and values

- `AttributeType` is an enum: `text`, `number`, `date`, `yes_no` and `url`.
  `validValue()` checks and normalizes a value, and throws a
  `ValueObjectException` with the reason: a text of 255 characters at most; a
  number with a comma or a dot as decimal separator; a date in `dd/mm/yyyy` or
  `yyyy-mm-dd`, stored as `yyyy-mm-dd`; yes/no as a bool or « oui », « non »,
  « true », « false », « 1 », « 0 »; an `http` or `https` URL. An empty value is
  no value. Every value is optional.
- The values are `AttributeValues`, an immutable map of attribute id to value,
  in the `jsonb` columns `equipment.attribute_values` and
  `equipment_unit.attribute_values` (Doctrine type `attribute_values`). A
  missing key is no value. The keys are sorted, as PostgreSQL sorts the keys of
  a `jsonb` object, so that two equal maps compare equal and Doctrine writes no
  empty change.
- `Equipment::changeAttributeValues()` and `changeUnitAttributeValues()` merge
  values by attribute id: null or an empty text removes a value, and the
  attributes that the call doesn't give keep their values. An id that is not an
  attribute of the category is refused. The web forms send every attribute of
  the category; MCP sends only the attributes it changes.
- In the Pooled mode, a unit value replaces the equipment value for this unit
  (`EquipmentUnit::effectiveAttributeValue()`). The Individual and Quantity
  modes have values on the equipment only (ADR 0012).

### Changing the definitions

- A type change converts each value through its text: `toText()` writes the
  value as it is displayed (a number with a decimal comma and no grouping, a date
  in `dd/mm/yyyy`, « Oui » or « Non »), then `validValue()` of the new type reads
  it. A value that the new type refuses is dropped. One rule covers every pair of
  types: to text, a value is always kept.
- `UpdateCategory` computes the `AttributeChange` and asks
  `Equipment::countDroppedBy()` for each equipment of the category before it
  changes anything. When the change drops values and their number is not the
  number that the member confirmed, it throws `AttributeValuesDropped` with the
  count. Otherwise, in one transaction (`TransactionRunner`), it changes the
  category, then calls `Equipment::applyAttributeChange()` on each equipment,
  which also changes its units, and saves them. The application service makes
  the change, not the category, as ADR 0004 asks.
- The confirmation is a second submission of the form, without JavaScript. The
  edit page answers 422 with the number of values that the change drops, and a
  hidden field `confirmedDrops` that carries this number. The submit button
  becomes « Confirmer et enregistrer ». If the count changes between the two
  submissions, the form asks again.

### Forms and pages

- The category form has a `CollectionType` of `AttributeDefinitionType` rows
  (hidden id, name, type, hidden position). The `form_collection` Stimulus
  controller of ADR 0026 gains « Monter » and « Descendre » buttons: they move
  the row and number the hidden positions, because the index of a row doesn't
  change when it moves. The server sorts the rows by position. A row keeps the
  id of an attribute of the category; any other row is a new attribute. There
  is no drag and drop: the buttons work with the keyboard, and WCAG 2.5.7 asks
  for an alternative to dragging anyway.
- `AttributeValuesType` builds one optional field per attribute, in the order of
  the category, named by the attribute id: a text input, a text input with
  `inputmode=decimal` for a number, a date input, a select (empty, Oui, Non), and
  a URL input. Each field checks its value with `AttributeType::validValue()`, so
  the form and the domain share the rules (ADR 0005). The equipment form and the
  forms that add and edit a unit use it. A unit field shows the value of its
  equipment in its help.
- The equipment page shows the attributes that have a value in a section of
  their own: a number in the French format, a date in `dd/mm/yyyy`, « Oui » or
  « Non », a URL as a link that opens in a new tab. The units table has a column
  with the values that each unit replaces.

### Search

- The search of `EquipmentRepository::search()`, used by the `list_equipment`
  tool, also matches the attribute values of the equipment and of their units.
  The DQL function `ATTRIBUTE_VALUES_TEXT` renders
  `jsonb_path_query_array(column, '$.*')::text`: the values only, without the
  attribute ids that are the keys, matched with `LOWER(...) LIKE` like the other
  fields.
- No index: the other fields of the search have none, and an association has a
  few hundred pieces of equipment. A trigram index (`pg_trgm`) can be added if
  the search becomes slow.

### MCP and chatbot

- ADR 0021 describes the tools: the attributes in `list_categories` and
  `get_equipment`, and `set_equipment_attributes`, by attribute name. The
  chatbot asks for a confirmation before it runs `set_equipment_attributes`
  (ADR 0024). The definitions are edited in the web pages, except the creation
  of attributes that issue #54 adds to the tools.

### Import of values

This section was added on 2026-12-15 for issue #54.

- `Application/Inventory/ImportEquipment` reads the values of a row by attribute
  name, with `validValue()` like the forms. A value that doesn't match the type
  of its attribute is not an error, because a spreadsheet often has a few odd
  cells (« ? », « 2025 » in a date column), and refusing the row would block the
  whole batch. The import writes the raw value on a line « Nom : valeur » at the
  end of the notes of the equipment, or of the unit, and the result lists each
  value moved to the notes, by row.
- In the Pooled mode, a value that every unit of a row has goes to the
  equipment, with the rule of `effectiveAttributeValue()`: every unit shows it,
  and a unit added later too. The comparison uses the values once read, so
  « 1,5 » and « 1.5 » are the same value.

## Consequences

- A new attribute type needs a case in `AttributeType`, a field in
  `AttributeValuesType`, a format in `equipment/_attribute_value.html.twig`, and
  its conversions follow from `toText()` and `validValue()`.
- The search reads dates as `yyyy-mm-dd`: a search for `15/03/2026` doesn't
  find a date attribute.
- Saving a category with many equipment loads them all when an attribute is
  removed or retyped. This is acceptable for the size of an association.
- Required attributes, choice lists and units of measure are out of scope.
  Issue #54 adds the attribute values to `import_equipment`.
- A value of the wrong type in an import stays in the notes as text. A member
  moves it to the attribute by hand after fixing it.
