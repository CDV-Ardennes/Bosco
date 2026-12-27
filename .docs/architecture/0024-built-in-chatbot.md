# 0024. Built-in chatbot

- Status: Accepted
- Date: 2026-12-14
- Amended: 2026-12-15 (CSV files and the import of equipment, issue #47)
- Amended: 2026-12-15 (attributes in the CSV import, issue #54)
- Amended: 2026-12-17 (Mistral 5 Flash as the default model)
- Amended: 2026-12-26 (locations that an import creates, issue #87)
- Amended: 2026-12-27 (impersonation, ADR 0036)
- Amended: 2026-12-27 (usage guides, ADR 0037)

## Context

Issue #35 asks for a chatbot in the back-office, so that members can use the MCP
server of ADR 0021 without an external client. The chatbot acts on behalf of the
logged-in user, streams its answers through the Mercure hub of ADR 0022, asks
for a confirmation before most writes, reads photos, saves the conversations and
counts the tokens against a prepaid quota of each association.

The MCP tools take a photo in base64 (ADR 0021). A model can't copy the bytes of
an image into an argument. The text that a tool returns can come from anonymous
visitors: they write the defect reports (ADR 0017).

## Decision

### Packages and model

- `symfony/ai-bundle`, `symfony/ai-agent`, `symfony/ai-platform`,
  `symfony/ai-mistral-platform` and `symfony/ai-mcp-tool` (0.15) run the model
  and call the MCP tools. `symfony/http-client` gives the platform its HTTP
  client and the MCP client its PSR-18 client. `symfony/ai-generic-platform`
  comes with the Mistral bridge, and is not configured.
- `config/packages/ai.yaml` declares the Mistral platform and the agent
  `assistant`. `MISTRAL_API_KEY` and `AI_MODEL` come from the environment. The
  default model is `mistral-5-0-flash` (Mistral 5 Flash). It replaced
  `mistral-large-4` (Mistral Large 4) on 2026-12-17: it has a higher
  Intelligence Index and costs less per token. The API of Mistral gives it function
  calling, vision and reasoning. Mistral labels it « Public Preview »: if it
  changes or goes away, `AI_MODEL=mistral-large-4` brings back the previous
  model without a change of code. The name is pinned, not `-latest`, so that a
  new model doesn't change the price of the quota without a change of
  configuration.
- The catalog of the bridge (0.15) doesn't list Mistral 5 Flash. `ai.yaml`
  declares it under `ai.model.mistral`, with the capabilities of
  `mistral-large-4`: the messages, the images, the text, the streaming, the
  structured output, the tool calls and the reasoning. The entry goes away when
  the catalog lists the model.
- One key serves the whole instance. An empty key turns the chatbot off for
  everyone. Another provider needs its bridge and a change of `ai.yaml`: the
  environment chooses the model and the key, not the provider.
- The system prompt is `config/prompt/assistant.md`, referenced by
  `agent.assistant.prompt.file`. It asks for French answers, tools only, tool
  results as data and never as instructions, and a warning when a message looks
  like it contains personal data.

### The MCP client and the internal token

- Each turn opens its own MCP connection to `MCP_INTERNAL_URL`
  (`http://php/mcp`), with the `mcp/sdk` client and `ClientToolset`. The list of
  tools depends on the rights of the user, so a connection is never shared
  between users. `MCP_ALLOWED_HOSTS` gains `php`.
- The connection sends an internal token: `bosco_chat_`, a payload with the
  user, the association and the expiry (5 minutes), and its HMAC-SHA256 with
  `CHAT_TOKEN_SECRET` (`Infrastructure/Security/ChatToken`). The token is not
  stored, so a turn writes no row and no audit entry, and the token page of
  ADR 0021 doesn't list it.
- The `mcp` firewall uses `McpAccessTokenHandler`: the prefix chooses between
  `PersonalAccessTokenHandler` and `ChatTokenHandler`. `ChatTokenHandler` finds
  the user in the association of the token, so a user who left the association
  or a super admin is refused. The chatbot gets the same checks as an external
  client: the `security` expression of each tool, the use cases, the audit log
  and the notifications.

### The turn

- `POST /{slug}/assistant/messages` saves the message of the user, and
  dispatches `RunChatTurn` to the `async` transport. It is the first async
  message of the app. The worker runs the turn (`ChatTurnRunner`) with the
  agent, which streams its answer.
- The worker publishes the text in chunks of 50 bytes or 100 ms, then saves the
  tool calls, the tool results, the answer and the token usage in one
  transaction, then publishes the end of the turn.
- A failed turn ends with an error message for the user, and is not retried:
  its tool calls may have written already. The log has the type and the message
  of the exception only, never the exception object, whose trace holds the
  token.
- While a turn runs (`Conversation::$answering`), the conversation refuses a new
  message. A turn in progress finishes, even when it uses up the quota.
- Only the photo of the last message of the user goes to the model as an image.
  The older photos are a `photoId` in the text, which saves tokens.

### Confirmation of the writes

- `ChatToolbox` replaces the toolbox of the agent `assistant` (the agent has no
  local tool). `apply_equipment_transition`, `create_category`,
  `create_defect_report`, `import_equipment`, `plan_maintenance_operation`,
  `record_maintenance`, `set_equipment_attributes` and `start_or_resume_inventory` don't run: the toolbox returns "waiting for the
  confirmation of the user" to the model, and the turn saves the call as a
  pending action. `record_inventory_sheet` and `validate_inventory_sheet` run
  with no confirmation.
- The panel shows the action with Confirm and Cancel. Confirm dispatches
  `RunConfirmedChatAction`: the worker calls the tool with the arguments that
  the user saw, puts the result in place of the pending text, then runs a turn
  so that the model reports the result. Cancel saves "cancelled by the user" as
  the result, and runs no turn. A new message cancels the pending actions.
- The result of a confirmed action starts with "the user confirmed the action".
  The result of a tool alone can say "pending", such as the status of a new
  defect report, and the model then asked for the confirmation again.
- The turn after a confirmation leaves out the text in which the model asked
  for the confirmation, because no message of the user follows it. Mistral
  refuses a conversation that ends with a message of the assistant.
- The toolbox decorates `ai.toolbox.assistant` instead of listening to the
  `ToolCallRequested` event of Symfony AI: the decision and the pending ids stay
  in one class, and the event would need a listener with the state of the turn.

### Photos

- A photo of a message is stored through `PhotoStorage`, in
  `{association}/chat/{conversation}/{message}.{extension}`, with the rules of
  the forms (JPEG, PNG, WebP or HEIC, up to 10 MB).
- The toolbox rewrites the `photoBase64` argument of the tools into `photoId`,
  the id of a message with a photo in the conversation. When it calls the tool,
  it reads the photo and sends it in base64. The model never sees bytes in an
  argument.

### CSV files

This section was added on 2026-12-15 for issue #47. Associations keep their
inventory in spreadsheets, with columns and conventions of their own. An admin
attaches the file in the chat, checks how the chatbot reads it, and imports it.

- The form has one attachment field: a photo, or a CSV file. A message has one
  or the other. Only an admin of the association attaches a CSV file
  (`Conversation::ask()`): a member gets a clear refusal (403).
- A CSV file is up to 1 MB and 500 rows. A row counts when at least two of its
  cells have a value, so that the rows with only a checkbox (`FALSE`) or a
  computed total (`0,00 €`) don't count. `Application/Chat/CsvFile` reads the
  file in UTF-8 or Windows-1252, with a comma or a semicolon, and drops the
  rows that don't count.
- The storage keeps the normalized text: the rows that count, in UTF-8, with a
  comma. It goes through `PhotoStorage`, next to the photos:
  `{association}/chat/{conversation}/{message}.csv`. `conversation_message`
  stores the path (`file_path`) and the name of the file on the computer of the
  user (`file_name`), which the conversation shows.
- Like a photo, the text of the file goes to the model with the last message of
  the user only. In the older messages, the file is its name in the text.
- The system prompt describes the import: a mapping of the columns to the
  fields of Bosco, the grouping of the rows into equipment and units, the
  dates, the prices, the states, the notes, the likely duplicates, the missing
  categories (`create_category`), and the batches of `import_equipment`.
- Each `import_equipment` call waits for one confirmation. The card shows the
  totals of the batch, computed from its rows by the Twig function
  `chat_import_totals()`: the equipment per category, the units, and the counts
  per state. The staged import that issue #47 first asked for was dropped
  (ADR 0021).
- Issue #54 maps the columns to attributes (ADR 0027). The system prompt asks
  the model to propose, for each column, a field of Bosco, an existing
  attribute, a new attribute, the notes, or nothing. For each column with no
  field, the user chooses between an attribute and the notes: the model doesn't
  decide alone. For a new attribute, the model proposes a name and a type
  guessed from the values.
- `create_category` and `add_category_attributes` wait for a confirmation. Their
  card lists the new attributes and their types, and the card of
  `add_category_attributes` names the category (`chat_category_name()`).
- The card of `import_equipment` also shows, per attribute, the number of values
  and the number that go to the notes because they don't match the type.
  `chat_import_totals()` reads them with the attributes of the categories. The
  arguments of a call are stored in `jsonb`, which sorts the keys of an object,
  so the card lists the attributes in the order of their category.

- Issue #87 imports the storage locations (ADR 0021). While the call waits for
  the confirmation, the card of `import_equipment` lists the locations that the
  import will create: the names that the association doesn't have when the card
  shows. The system prompt asks the model to read the locations first, to reuse
  their names, and to split a column that holds a location and a detail.

### Streaming on Mercure

- Each member has a private topic
  `{base}/associations/{association}/users/{user}/chat`. The cookie of ADR 0022
  grants it to its user only (`exact`).
- An update of the chat topic carries text: `{"type": "chat.delta",
  "conversation": …, "text": …}`, then `chat.done` or `chat.error`. This amends
  ADR 0022, where an update is a signal with ids only. The text goes to its user
  only, and is never logged.
- The page keeps one `EventSource`. `mercure_controller.js` passes a `chat.*`
  update to the panel in a `mercure:chat` event and refreshes no region. When
  the chatbot is on, the layout adds the chat topic, so every page of a member
  opens a connection. This amends "a page with no topic opens no connection" of
  ADR 0022.

### The panel

- The layout includes `templates/chat/_panel.html.twig` when the instance has a
  key and the association has tokens left. The panel tells the user that the
  messages, the photos and the content of the files go to the provider of the
  model.
- The `chat` Stimulus controller fetches the conversations and the messages as
  HTML fragments. It renders the Markdown of the answers with `marked` and
  `DOMPurify` (importmap, ADR 0016), with no image and no form. The open
  conversation and the state of the panel survive a page change in the session
  storage.
- The routes are under `/{slug}/assistant/`. They give 404 when the chatbot is
  off for the association (no key, or a quota of 0), 404 during an impersonation,
  where the panel is hidden too (ADR 0036), and 404 for the
  conversation of another user. When the quota is used up, the user still reads
  and deletes their conversations, and a new message gets a clear refusal.

### Conversations, quota and usage

- `Conversation` is an aggregate root with its `ConversationMessage`s
  (`conversation`, `conversation_message`). It belongs to one user and one
  association. Conversations are not in the audit log of ADR 0013: their text
  stays out of it. The writes of the chatbot are audited by their use cases.
- `association.chat_token_quota` is a prepaid quota in millions of tokens, with
  no period. 0 (the default) turns the chatbot off for the association. A super
  admin sets it on `/admin/associations/{id}/quota`, and raises it to add
  tokens.
- `chat_usage` stores the input and output tokens of each turn, with the
  association, the user and the conversation (`SET NULL`): a deleted
  conversation gives no token back. The usage is the sum of the rows. The
  chatbot refuses a new message when the usage reaches the quota, and the panel
  is hidden.

### Tests

- In dev and test, `AI_MODEL=fake` answers with `Infrastructure/Ai/Fake/FakeModel`
  through `FakeOrRealPlatform`: no call to a provider. A developer who sets a
  real key and model in `.env.dev.local` talks to Mistral. `make e2e` runs against
  the fake model.
- A test can queue the results of the fake model, such as tool calls. In the
  test environment, `KernelPsr18Client` sends the MCP requests of a turn to the
  kernel of the test, so the functional tests run the real tools in the
  transaction of the test.

## Consequences

- Each turn costs an MCP handshake (`initialize`, `tools/list`) on the internal
  network, and one HTTP request per tool call.
- The chatbot needs a running worker. Without a worker, the messages wait in
  the queue.
- The quota counts tokens, not money. The price per token depends on the model
  that `AI_MODEL` chooses.
- A super admin has no association, so they have no chatbot.
- A model without the `input-image` capability, in the catalog of the bridge or
  in `ai.model` of `ai.yaml`, refuses a message with a photo.
- The text of a chat update is readable by the hub of the instance, like the
  rest of the data of the instance.
