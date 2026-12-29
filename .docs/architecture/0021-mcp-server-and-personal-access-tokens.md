# 0021. MCP server and personal access tokens

- Status: Accepted
- Date: 2026-12-14
- Amended: 2026-12-15 (`create_category` and the rows of `import_equipment`, issue #47)
- Amended: 2026-12-15 (attribute values in `import_equipment`, attributes in
  `create_category`, `add_category_attributes`, issue #54)
- Amended: 2026-12-26 (`list_locations`, locations in `list_equipment`,
  `get_equipment` and `import_equipment`, issue #87)
- Amended: 2026-12-27 (impersonation, ADR 0036)
- Amended: 2026-12-27 (`read_usage_guide`, ADR 0037)
- Amended: 2026-12-29 (missing units, replaced drafts, refused arguments, `isError`
  results and URL of the session, issue #99)

## Context

Issue #32 asks for an MCP (Model Context Protocol) server, so that LLM clients can
read the equipment, report defects, import equipment and run an inventory in
natural language. The first client is the chatbot of the team; other MCP clients
must work too. The issue asks for API Platform, and for personal access tokens
that an OAuth2 server can replace later.

Until now, every request comes from a browser with a session (ADR 0011), and the
association comes from the `/{slug}` prefix of the URL (ADR 0007). An MCP client
sends JSON-RPC requests to one URL, without a session cookie and without a slug.

## Decision

### Packages and endpoint

- `api-platform/symfony` and `api-platform/mcp` declare the tools.
  `symfony/mcp-bundle` serves them with the Streamable HTTP transport on `/mcp`
  (`config/packages/mcp.yaml`). `nyholm/psr7` gives the bundle its PSR-17
  factories, and `symfony/expression-language` evaluates the `security`
  expression of each tool. The MCP integration of API Platform is marked
  experimental upstream.
- API Platform serves the MCP tools only. It has no REST resource, no
  documentation and no entrypoint, and its Doctrine integration is off
  (`config/packages/api_platform.yaml`). The `/api` routes that it still loads
  (JSON-LD contexts, `genid`) are behind the `main` firewall.
- The structured content of the tools is JSON-LD, the default of API Platform.
- `mcp.servers.default.http.allowed_hosts` comes from `MCP_ALLOWED_HOSTS`: the
  bundle refuses the other hosts, against DNS rebinding.
- The MCP sessions use the `file` store of the bundle, in the cache directory,
  like the PHP sessions of the web pages today.

### Personal access tokens

- `PersonalAccessToken` is an aggregate root, in the table
  `personal_access_token`. It references its association and its owner
  (`ON DELETE CASCADE` for both), and has a label, an optional expiry date, the
  time of the last use and the time of the revocation.
- The secret is `bosco_pat_` followed by 256 random bits in base64url. The prefix
  lets secret scanners recognise a leaked token. The table stores the SHA-256
  hash of the secret only: the secret has enough entropy for a fast hash, and the
  hash allows the lookup of the token. The page shows the secret once, in the
  response to the form, with `Cache-Control: no-store`.
- A super admin has no association, so `PersonalAccessToken::issue()` refuses
  them.
- The expiry is chosen at the creation: 30, 90 or 365 days, or never.
- The token is followed by the audit log (ADR 0013), without `token_hash`.
  `PersonalAccessTokenRepository::markUsed()` writes `last_used_at` in one UPDATE
  query, outside the unit of work, so a use writes no audit entry.
- `/{slug}/jetons` lists the tokens of the member. An admin of the association
  also sees the tokens of every member, and can revoke them
  (`PersonalAccessTokenVoter::REVOKE`). A super admin who impersonates a user
  can't create a token (ADR 0036).

### Authentication and tenant

- The `mcp` firewall (`^/mcp`) is stateless and uses the `access_token`
  authenticator with `PersonalAccessTokenHandler`. An unknown, revoked or
  expired token gives 401 with `WWW-Authenticate: Bearer`.
- The user of the request is the owner of the token. The tools read the
  association from this user (`Infrastructure/Mcp/CurrentMember`), which is the
  association of the token. No tool has an association argument. This replaces
  the slug of ADR 0007 for the MCP requests only.
- OAuth2 can come later as another token handler on the same firewall, with the
  metadata of RFC 9728, as the API Platform documentation describes. The tools
  don't change.

### Tools and access

- Each tool is a class of `src/Infrastructure/Mcp/` with `#[McpTool]`: the class
  is the output, an input class gives the JSON schema, and a state processor
  calls the use cases and the repositories. A tool returns one object, never a
  bare list, so that API Platform doesn't build a Hydra collection.
- `list_categories`, `list_locations`, `list_equipment`, `get_equipment` and
  `create_defect_report` need `AssociationVoter::MEMBER`. `create_category`,
  `add_category_attributes`, `import_equipment`, `apply_equipment_transition`, `start_or_resume_inventory`,
  `record_inventory_sheet`, `validate_inventory_sheet`, `list_maintenance`,
  `plan_maintenance_operation`, `record_maintenance` and
  `set_equipment_attributes` need
  `AssociationVoter::ADMIN`. This is stricter than the web pages, where a member
  can create equipment and run an inventory: an agent acts quickly and on many
  items, so the issue keeps these changes for the admins. The `security`
  expression also hides from `tools/list` the tools that the user can't call.
- The mutations go through the existing use cases, so the audit log and the
  notifications (ADR 0020) work as in the web pages. The reporter of a defect is
  the owner of the token.
- `import_equipment` calls `Application/Inventory/ImportEquipment`: up to 250
  rows, all or nothing. When a row has an error, nothing is saved and the
  errors come back by row index. The rows reference their category by id. The
  tool only creates equipment: it never changes an existing one.
- Issue #47 changed the rows. A row takes an initial state of ADR 0012
  (`planned`, `in_service`, `missing` or `out_of_service`) and a
  `statusComment` for `out_of_service`. `units` replaces `unitLabels`: a list
  of `{label, state, notes, priceAtArrival, statusComment}`, where only the
  label is required. A unit with no state takes the state and the status
  comment of its row. The `dryRun` flag is removed: in the chatbot, the
  confirmation card of ADR 0024 is the preview. The limit goes from 50 to 250
  rows, so that a CSV file of 500 rows takes two calls.
- Issue #47 first asked for a staged import: `import_equipment` would check and
  keep the rows in a cache pool for one hour, and a `commit_import` tool would
  save them all with one confirmation. It was dropped: the cache pool, the
  scope of a staged import and its expiry are a lot of code for one
  confirmation less every 250 rows.
- `create_category` calls `Application/Inventory/CreateCategory` with a name, a
  processing mode and an optional description. A name that the association
  already has is refused with `InvalidToolInput`, like the category form
  (ADR 0009).
- `record_inventory_sheet` finds a unit by its id or by its label
  (`Equipment::unitByLabel()`), and refuses a state that no transition reaches,
  like the form of ADR 0014. Its `result` is `present`, `out_of_service` or
  `missing`.
- A second call of `record_inventory_sheet` on an item that has a draft replaces
  the result and the comment of this draft, through `UpdateInventorySheet`. The
  photo stays, unless the call gives a new one. The admins are not notified
  again. A validated sheet is final, so the call is refused.
- `record_inventory_sheet` refuses an argument that the processing mode doesn't
  use, such as `state` for a pooled unit, and names the argument to use instead.
  The tool ignored these arguments before, and recorded a missing unit as
  present.
- Every tool refuses an argument that it doesn't have, in the nested objects too.
  API Platform drops these arguments, so `RefuseUnknownArguments` decorates its
  MCP state provider. The check is not `additionalProperties: false` in the JSON
  schema, because a call that the schema refuses is a JSON-RPC error (see below).
- `apply_equipment_transition` applies `send_to_maintenance`,
  `return_to_service` or `put_out_of_service` to an equipment, or to one unit of
  a pooled equipment found by its id or by its label. The other transitions are
  not offered: `decommission` is final, `commission` is a decision of the
  association, and `declare_missing` and `find` are results of an inventory.
  `send_to_maintenance` and `put_out_of_service` take an optional
  `statusComment` (ADR 0012). It returns the view of `get_equipment`, like
  `set_equipment_attributes`. `get_equipment` and `list_equipment` return the
  status comment of the equipment and of its units.
- `validate_inventory_sheet` validates a draft that exists, by its sheet id,
  through `Application/Inventory/ValidateInventorySheet`. No tool closes a
  session: closing marks every unit with no sheet as missing, so it stays in the
  web pages. The inventory tools return the URL of the session
  (`inventory.url`), where an admin closes it. This URL is on `DEFAULT_URI`, not
  on the host of the request: the chatbot calls the server on an internal host.
- Issue #45 adds the maintenance tools of ADR 0026. `list_maintenance` reads
  every planned operation and the maintenances, 25 per page, of the association
  or of one equipment. `plan_maintenance_operation` plans an operation on an
  equipment or on a unit. `record_maintenance` records a maintenance: the planned
  operations that were done, by id, and the extra operations. The performer is
  the owner of the token, or the `performerName` that the call gives. The costs
  are in euro cents, like the prices of `import_equipment`. No tool edits or
  deletes maintenance: these changes stay in the web pages.
- Issue #52 adds the custom attributes of ADR 0027. `list_categories` returns
  the attributes of each category (`name`, `type`). `get_equipment` returns the
  values of the equipment, and the own values of each unit, as lists of
  `{name, value}` in the order of the category. `set_equipment_attributes`
  (`AssociationVoter::ADMIN`, like the other writes) sets values of an
  equipment, or of a unit found by its id or by its label, by attribute name.
  A null or empty value removes it, and the attributes that the call doesn't
  list keep their values. The tool returns the view of `get_equipment`
  (`output: GetEquipment::class`). `list_equipment` searches the attribute
  values too.
- Issue #54 lets the tools create attributes, so that the chatbot can import the
  columns of a CSV file as attributes. `create_category` takes an optional list
  of attributes (`{name, type}`), and `add_category_attributes`
  (`AssociationVoter::ADMIN`) adds attributes at the end of the list of a
  category, through `Application/Inventory/AddCategoryAttributes`. A name that
  the category already has, without regard to case, is refused. An added
  attribute changes no value, so no equipment is loaded. No tool renames,
  removes or retypes an attribute: these changes drop or convert values
  (ADR 0027), and stay in the web pages.
- Issue #54 adds `attributes` to the rows of `import_equipment` and to the
  entries of `units`: a JSON object of values by attribute name, such as
  `{"Couleur": "Noir"}` (`additionalProperties` in the schema). The issue asked
  for a map, not the list of `{name, value}` of `set_equipment_attributes`: a
  call of 250 rows costs fewer tokens. In the Individual and Quantity modes, the
  values of the row go to the equipment. In the Pooled mode, the values of an
  entry of `units` go to the unit, and a value that every unit of the row has
  goes to the equipment, so that a unit added later shows it too. A value stays
  on the units when the row gives another value for this attribute. An
  attribute name that the category doesn't have is a row error. A value that
  doesn't match its type is not an error: it goes to the notes (ADR 0027), and
  the output lists it in `valuesInNotes` (`row`, `unitLabel`, `name`, `value`).
- Issue #54 asked to check the values at the staging of the import and to show
  their counts on the card of `commit_import`. The staged import was dropped
  (see above): `import_equipment` checks and saves them in one call, and its
  confirmation card in the chatbot shows the counts (ADR 0024).
- `read_usage_guide` returns the text of the usage guide of an equipment to the
  members (ADR 0037).
- Issue #87 adds the storage locations of ADR 0012. `list_locations` returns the
  locations with their number of equipment, and `list_equipment` takes a
  `locationId`. `get_equipment` returns the location and the detail of the
  equipment. For each unit, it returns the effective location and detail, so that
  a model doesn't have to apply the rule of ADR 0012. No tool renames, deletes or
  creates a location alone, and no tool moves an equipment: these changes stay in
  the web pages.
- The rows of `import_equipment` and the entries of `units` take a `location`, by
  name, and a `locationDetail`. The name is matched without regard to case. The
  import creates a missing location once for all its rows, in the transaction of
  the equipment, and lists it in `createdLocations`. An import with an error
  creates no location. A location that every unit of a row has goes to the
  equipment, like the attribute values, and so does a shared detail. The location
  stays on the units when the row gives another one, or gives a detail that a
  unit doesn't have: each unit keeps the place that the call gives.
- API Platform hides the message of an exception that is not an HTTP exception
  and not mapped to a status below 500. `exception_to_status` maps the domain
  exceptions and `Infrastructure/Mcp/InvalidToolInput` to 422, so the model reads
  why a call is refused and can fix it. Since `api-platform/mcp` 5.0.15, the
  reason is a tool result with `isError: true`, as the MCP specification asks,
  and no longer a JSON-RPC error, which a client may not show to the model.
- A call that the JSON schema refuses, such as a value out of an enum or a missing
  required argument, is still a JSON-RPC error (`-32602`), in API Platform 5.1.1
  too. The message has the reason, but the model of the chatbot reads only that
  the tool failed.

### Photos and prompts

- A tool receives a photo in base64. `Infrastructure/Mcp/Photo/Base64Photo`
  checks it with the rules of the forms (JPEG, PNG, WebP or HEIC, up to 10 MB,
  ADR 0014) and gives a `PhotoUpload` to the use case. The paths in the
  `PhotoStorage` don't change.
- Two MCP prompts, `inventory_from_photos` and `report_defect_from_photo`, guide
  a model with vision: read the mark on the item ("M4"), match it to a unit, ask
  the user when the mark is unreadable or ambiguous, and send the photo with the
  sheet or the report. They are services of `Infrastructure/Mcp/Prompt/` with
  the `#[McpPrompt]` attribute of the MCP SDK, because API Platform has no
  prompts. They hold no data of the association.
- The vision runs in the client. The client must send the bytes of the photo in
  the call: the chatbot of the team does it.

## Consequences

- An LLM client acts in Bosco on behalf of one member, in one association, with
  the rights of this member. A leaked token gives these rights until it is
  revoked or expires.
- A request on `/mcp` reads the token, then writes `last_used_at`: one query
  more per request.
- The MCP integration of API Platform is experimental, so a minor version can
  change its API. The tests call the real endpoint, so they catch such a change.
- The tool provider of API Platform maps the top level of the arguments only.
  The rows of `import_equipment` and their units arrive as arrays, already
  checked against the JSON schema, and the processor reads them as arrays.
- A call of 250 rows is one HTTP request and one transaction. If a larger
  import turns out too slow or too large for the model, an asynchronous import
  can replace it.
- The `file` session store works on one server. Several servers would need the
  `cache` or `framework` store on a shared backend, and a new ADR.
- Clients that can't send the bytes of a photo (such as Claude Desktop with an
  image in the chat) can read the marks, but can't attach the photo. An upload
  endpoint that returns a photo id can solve this later.
