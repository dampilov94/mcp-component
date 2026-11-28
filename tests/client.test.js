// End-to-end test of the Node bridge: a real MCP client talks to client/index.js over stdio,
// and the bridge talks to a mock modxMCP endpoint. No real site is contacted.
const test = require("node:test");
const assert = require("node:assert/strict");
const http = require("node:http");
const path = require("node:path");
const { Client } = require("@modelcontextprotocol/sdk/client/index.js");
const { StdioClientTransport } = require("@modelcontextprotocol/sdk/client/stdio.js");

const TOKEN = "mcp_" + "a".repeat(64);
const object = (properties = {}, required = []) => ({ type: "object", properties, required, additionalProperties: false });
const tool = (action, extra = {}) => ({
  name: `modx_${action}`, action, description: `Test tool ${action}.`,
  inputSchema: object(), outputSchema: { type: "object", properties: {}, additionalProperties: true },
  effect: { read_only: true, destructive: false, reversible: true, open_world: false },
  scope: "read", group: "core", ...extra,
});

function mockSite() {
  const state = { requests: [], hash: "h1", revision: "r1", prompts: [
    { name: "study_site", title: "Изучить сайт", description: "Карта сайта.", arguments: [] },
    { name: "audit", title: "Провести аудит", description: "Аудит.", arguments: [{ name: "focus", description: "Фокус", required: false }] },
  ], tools: [
    tool("site_info"),
    tool("help", { inputSchema: object({ topic: { type: "string" } }) }),
    tool("describe", { inputSchema: object({ kind: { type: "string", pattern: "^[a-z]+$" } }) }),
    tool("get", { inputSchema: object({ kind: { type: "string" }, id: { type: "integer" }, key: { type: "string" } }) }),
    tool("read_file", { inputSchema: object({ source: { type: "integer" }, path: { type: "string" } }) }),
    tool("write_file", { inputSchema: object({ source: { type: "integer" }, path: { type: "string" }, content: { type: "string" }, expected_revision: { type: "string" } }),
      effect: { read_only: false, destructive: true, reversible: true, open_world: false } }),
    tool("edit_file", { inputSchema: object({ source: { type: "integer" }, root: { type: "string" }, path: { type: "string" }, expected_revision: { type: "string" } }),
      effect: { read_only: false, destructive: true, reversible: true, open_world: false } }),
    tool("undo", { inputSchema: object({ confirm: { type: "boolean" } }), effect: { read_only: false, destructive: true, reversible: true, open_world: false } }),
    tool("bulk_resources", { inputSchema: object({ dry_run: { type: "boolean" } }), effect: { read_only: false } }),
    tool("replace", { effect: { read_only: false } }),
    tool("invoke", { inputSchema: object({ op: { type: "string" } }), effect: { read_only: false } }),
    tool("update", {
      inputSchema: object({ kind: { type: "string" }, id: { type: "integer" }, key: { type: "string" }, expected_revision: { type: "string" } }, ["kind"]),
      effect: { read_only: false, destructive: true, reversible: true, open_world: false },
    }),
  ] };
  const server = http.createServer((req, res) => {
    let raw = "";
    req.on("data", (chunk) => { raw += chunk; });
    req.on("end", () => {
      const reply = (status, body) => {
        res.writeHead(status, { "Content-Type": "application/json; charset=utf-8" });
        res.end(JSON.stringify(body));
      };
      if (req.headers["x-mcp-token"] !== TOKEN) return reply(401, { ok: false, error: { code: "unauthorized", message: "Unauthorized" } });
      const body = JSON.parse(raw);
      state.requests.push(body);
      const meta = { manifest: state.hash, ...(body.request_id ? { request_id: body.request_id } : {}) };
      if (state.warnings) meta.warnings = state.warnings;
      const ok = (result) => reply(200, { ok: true, result, meta });
      switch (body.action) {
        case "manifest":
          return ok({ protocol: 2, server_version: "2.0.0", hash: state.hash, instructions: "Mock site.", tools: state.tools, prompts: state.prompts });
        case "prompt":
          if (!state.prompts.some((item) => item.name === body.args.name)) {
            return reply(404, { ok: false, error: { code: "not_found", message: `Unknown prompt '${body.args.name}'.` }, meta });
          }
          if (body.args.arguments?.focus === "too long") {
            return reply(400, { ok: false, error: { code: "validation_failed", message: "arguments.focus is too long." }, meta });
          }
          return ok({ description: "Аудит.", messages: [{ role: "user", content: { type: "text", text: `Аудит: ${JSON.stringify(body.args.arguments ?? {})}` } }] });
        case "site_info":
          return ok({ site_name: "Mock", counts: { chunks: 3 } });
        case "help":
          return body.args.topic
            ? ok({ topics: ["index", "acl"], topic: body.args.topic, content: `# ${body.args.topic}` })
            : ok({ topics: ["index", "acl"], topic: "index", content: "# index" });
        case "describe":
          return reply(404, { ok: false, error: { code: "not_found", message: `Unknown kind '${body.args.kind}'. Token ${TOKEN}`, details: { hint: "list kinds" } }, meta });
        case "get":
          return ok({ kind: body.args.kind, id: body.args.id, key: body.args.key, revision: state.revision });
        case "read_file":
          return ok({ path: "css/site.css", revision: "file-before" });
        case "write_file":
          return ok({ files: [{ path: "css/site.css", revision: "file-after", op: "update" }] });
        case "edit_file":
          return ok({ root: "s3", path: "css/site.css", revision: "file-edited" });
        case "undo":
          return ok({ performed: true });
        case "bulk_resources":
          return ok({ dry_run: body.args.dry_run === true, objects: [{ id: 91, revision: "after-bulk" }] });
        case "replace":
          return ok({ objects: [{ kind: "chunk", id: 92, revision: "after-replace" }] });
        case "invoke":
          return body.args.op === "rename" ? ok({ renamed: { kind: "chunk", id: 92 }, changeset_id: 10 })
            : ok({ applied: true, original_id: 91, draft_id: 93, changeset_id: 11 });
        case "update":
          // Object 7 (by id) and the setting "s7" (by key) are the two objects the mock tracks revisions for.
          if ((body.args.id === 7 || body.args.key === "s7") && body.args.expected_revision !== state.revision) {
            return reply(409, { ok: false, error: { code: "revision_conflict", message: "changed" }, meta });
          }
          if (body.args.id === 7 || body.args.key === "s7") state.revision = "r" + (Number(state.revision.slice(1)) + 1);
          return ok({ kind: body.args.kind, ...(body.args.key !== undefined ? { key: body.args.key } : { id: body.args.id ?? 1 }),
            ...(body.args.id === 7 || body.args.key === "s7" ? { revision: state.revision } : {}) });
        default:
          return reply(400, { ok: false, error: { code: "unknown_action", message: "Unknown action." }, meta });
      }
    });
  });
  return new Promise((resolve) => server.listen(0, "127.0.0.1", () => resolve({ server, state, url: `http://127.0.0.1:${server.address().port}/api.php` })));
}

async function connect(url, token = TOKEN) {
  const transport = new StdioClientTransport({
    command: process.execPath,
    args: [path.resolve(__dirname, "..", "client", "index.js")],
    // Explicit values win over any local .env, so the test can never reach a real site.
    env: { ...process.env, MODX_MCP_SITE_URL: url, MODX_MCP_TOKEN: token, MODX_MCP_TIMEOUT_MS: "5000" },
    stderr: "ignore",
  });
  const client = new Client({ name: "test", version: "0" }, { capabilities: {} });
  await client.connect(transport);
  return client;
}

test("bridge serves the site's manifest and proxies calls", async (t) => {
  const site = await mockSite();
  const client = await connect(site.url);
  t.after(async () => { await client.close(); site.server.close(); });

  await t.test("instructions come from the site", () => {
    assert.equal(client.getInstructions(), "Mock site.");
  });

  await t.test("tools are built from the manifest", async () => {
    const { tools } = await client.listTools();
    assert.deepEqual(tools.map((item) => item.name), ["modx_site_info", "modx_help", "modx_describe", "modx_get", "modx_read_file", "modx_write_file", "modx_edit_file", "modx_undo", "modx_bulk_resources", "modx_replace", "modx_invoke", "modx_update"]);
    const read = tools.find((item) => item.name === "modx_site_info");
    assert.equal(read.annotations.readOnlyHint, true);
    assert.equal(read.inputSchema.properties._request_id, undefined);
    const write = tools.find((item) => item.name === "modx_update");
    assert.equal(write.annotations.readOnlyHint, false);
    assert.equal(write.annotations.destructiveHint, true);
    assert.equal(write.inputSchema.properties._request_id.type, "string");
  });

  await t.test("a read call returns compact text and structured content", async () => {
    const result = await client.callTool({ name: "modx_site_info", arguments: {} });
    assert.equal(result.isError, undefined);
    assert.deepEqual(result.structuredContent, { site_name: "Mock", counts: { chunks: 3 } });
    assert.equal(result.content[0].text, '{"site_name":"Mock","counts":{"chunks":3}}');
    const sent = site.state.requests.at(-1);
    assert.equal(sent.v, 2);
    assert.equal(sent.request_id, undefined);
    assert.match(sent.session_id, /^[A-Za-z0-9_-]{16,128}$/);
  });

  await t.test("warnings are a separate redacted text block on success and failure", async () => {
    site.state.warnings = ["Проверь результат.", `Unexpected token text: ${TOKEN}`, 123];
    try {
      const result = await client.callTool({ name: "modx_site_info", arguments: {} });
      assert.deepEqual(JSON.parse(result.content[0].text), result.structuredContent);
      assert.equal(result.content[1].text, "Warnings:\n- Проверь результат.\n- Unexpected token text: [redacted]");
      const failure = await client.callTool({ name: "modx_describe", arguments: { kind: "unknown" } });
      assert.equal(failure.isError, true);
      assert.equal(failure.content[1].text, result.content[1].text);
    } finally { delete site.state.warnings; }
  });

  await t.test("file revisions follow normalized media source paths", async () => {
    await client.callTool({ name: "modx_read_file", arguments: { source: 3, path: "css/site.css" } });
    const write = (source, path) => client.callTool({ name: "modx_write_file", arguments: { source, path, content: "body {}" } });
    await write(4, "css/site.css");
    assert.equal(site.state.requests.at(-1).args.expected_revision, undefined);
    await write(3, "css\\.\\site.css");
    assert.equal(site.state.requests.at(-1).args.expected_revision, "file-before");
    await write(3, "css/site.css");
    assert.equal(site.state.requests.at(-1).args.expected_revision, "file-after");
  });

  await t.test("line edits of a file are tracked by root id or source", async () => {
    await client.callTool({ name: "modx_read_file", arguments: { source: 3, path: "css/site.css" } });
    const edit = (args) => client.callTool({ name: "modx_edit_file", arguments: { path: "css/site.css", ...args } });
    await edit({ root: "s9" });
    assert.equal(site.state.requests.at(-1).args.expected_revision, undefined);
    await edit({ root: "s3" });
    assert.equal(site.state.requests.at(-1).args.expected_revision, "file-before");
    await edit({ source: 3 });
    assert.equal(site.state.requests.at(-1).args.expected_revision, "file-edited");
  });

  await t.test("a write call gets a request ID and never forwards _request_id as an argument", async () => {
    const auto = await client.callTool({ name: "modx_update", arguments: { kind: "chunk" } });
    assert.match(auto._meta.request_id, /^[A-Za-z0-9_-]{16,128}$/);
    assert.equal(site.state.requests.at(-1).request_id, auto._meta.request_id);
    const given = await client.callTool({ name: "modx_update", arguments: { kind: "chunk", _request_id: "retry-id-0000000001" } });
    assert.equal(given._meta.request_id, "retry-id-0000000001");
    assert.deepEqual(site.state.requests.at(-1).args, { kind: "chunk" });
  });

  await t.test("the revision last seen is sent when the model omits expected_revision", async () => {
    const update = (args) => client.callTool({ name: "modx_update", arguments: { kind: "chunk", id: 7, ...args } });
    const sent = () => site.state.requests.at(-1).args.expected_revision;

    await update({});
    assert.equal(sent(), undefined, "nothing is known about an object that was never read");
    await client.callTool({ name: "modx_get", arguments: { kind: "chunk", id: 7 } });
    assert.equal((await update({})).isError, undefined);
    assert.equal(sent(), "r1", "revision from the read");
    assert.equal((await update({})).isError, undefined);
    assert.equal(sent(), "r2", "revision from the previous write");

    site.state.revision = "r9";   // somebody else changed the object
    const conflict = await update({});
    assert.equal(conflict.isError, true);
    assert.match(conflict.content[0].text, /revision_conflict/);
    await client.callTool({ name: "modx_get", arguments: { kind: "chunk", id: 7 } });
    assert.equal((await update({})).isError, undefined);
    assert.equal(sent(), "r9", "after re-reading, the write goes through");

    await update({ expected_revision: "r10" });
    assert.equal(sent(), "r10", "an explicit revision is never replaced");
    await client.callTool({ name: "modx_undo", arguments: { confirm: true } });
    await update({});
    assert.equal(sent(), undefined, "an undo forgets every remembered revision");
  });

  await t.test("the revision last seen is sent for an object addressed by key", async () => {
    site.state.revision = "r1";
    const update = (args) => client.callTool({ name: "modx_update", arguments: { kind: "system_setting", key: "s7", ...args } });
    const sent = () => site.state.requests.at(-1).args.expected_revision;

    await update({ expected_revision: "r1" });
    assert.equal(sent(), "r1");
    assert.equal(site.state.revision, "r2");
    assert.equal((await update({})).isError, undefined);
    assert.equal(sent(), "r2", "revision from the previous write, found by key");
    assert.equal((await update({})).isError, undefined);
    assert.equal(sent(), "r3", "and again");

    await client.callTool({ name: "modx_get", arguments: { kind: "system_setting", key: "s7" } });
    assert.equal((await update({})).isError, undefined);
    assert.equal(sent(), "r4", "revision from the read, found by key");

    // An object with the same number as an id is a different object from the one with that key.
    await client.callTool({ name: "modx_get", arguments: { kind: "system_setting", key: "7" } });
    await client.callTool({ name: "modx_update", arguments: { kind: "system_setting", id: 7 } });
    assert.equal(sent(), undefined, "an id is never matched against a remembered key");

    site.state.revision = "r20";   // somebody else changed the setting
    const conflict = await update({});
    assert.equal(conflict.isError, true);
    assert.match(conflict.content[0].text, /revision_conflict/);
    assert.equal((await update({})).isError, true, "the stale revision was forgotten, so the write is refused again");
    assert.equal(sent(), undefined);
  });

  await t.test("batch edits refresh revisions and draft apply and rename forget superseded states", async () => {
    const run = (action, args = {}) => client.callTool({ name: `modx_${action}`, arguments: args });
    const resource = { kind: "resource", id: 91 };
    const chunk = { kind: "chunk", id: 92 };
    const sent = () => site.state.requests.at(-1).args.expected_revision;
    await run("get", resource);
    await run("bulk_resources", { dry_run: true });
    await run("update", resource);
    assert.equal(sent(), site.state.revision);
    await run("bulk_resources");
    await run("update", resource);
    assert.equal(sent(), "after-bulk");
    await run("replace");
    await run("update", chunk);
    assert.equal(sent(), "after-replace");
    await run("get", resource);
    await run("invoke", { op: "apply_draft" });
    await run("update", resource);
    assert.equal(sent(), undefined);
    await run("get", chunk);
    await run("invoke", { op: "rename" });
    await run("update", chunk);
    assert.equal(sent(), undefined);
  });

  await t.test("invalid arguments are rejected before any request", async () => {
    const before = site.state.requests.length;
    const result = await client.callTool({ name: "modx_describe", arguments: { kind: "Not Valid" } });
    assert.equal(result.isError, true);
    assert.match(result.content[0].text, /Invalid arguments/);
    const unknown = await client.callTool({ name: "modx_site_info", arguments: { extra: 1 } });
    assert.equal(unknown.isError, true);
    assert.equal(site.state.requests.length, before);
  });

  await t.test("site errors carry the code and never the token", async () => {
    const result = await client.callTool({ name: "modx_describe", arguments: { kind: "nope" } });
    assert.equal(result.isError, true);
    assert.match(result.content[0].text, /MODX not_found \(HTTP 404\): Unknown kind 'nope'/);
    assert.match(result.content[0].text, /details=\{"hint":"list kinds"\}/);
    assert.ok(!result.content[0].text.includes(TOKEN));
    assert.match(result.content[0].text, /\[redacted\]/);
  });

  await t.test("an unknown tool is reported, not sent", async () => {
    const result = await client.callTool({ name: "modx_delete", arguments: {} });
    assert.equal(result.isError, true);
    assert.match(result.content[0].text, /not available for this token/);
  });

  await t.test("a changed manifest hash refreshes the tool list", async () => {
    const changed = new Promise((resolve) => {
      client.fallbackNotificationHandler = async (notification) => {
        if (notification.method === "notifications/tools/list_changed") resolve();
      };
    });
    site.state.hash = "h2";
    site.state.tools = site.state.tools.filter((item) => item.action !== "update");
    await client.callTool({ name: "modx_site_info", arguments: {} });
    await changed;
    const { tools } = await client.listTools();
    assert.ok(!tools.some((item) => item.name === "modx_update"));
    const gone = await client.callTool({ name: "modx_update", arguments: { kind: "chunk" } });
    assert.equal(gone.isError, true);
  });

  await t.test("prompts come from the manifest and a hash change announces them", async () => {
    const { prompts } = await client.listPrompts();
    assert.deepEqual(prompts.map((item) => item.name), ["study_site", "audit"]);
    assert.equal(prompts[1].title, "Провести аудит");
    assert.deepEqual(prompts[1].arguments, [{ name: "focus", description: "Фокус", required: false }]);
    assert.ok(client.getServerCapabilities().prompts.listChanged);
    const changed = new Promise((resolve) => {
      client.fallbackNotificationHandler = async (notification) => {
        if (notification.method === "notifications/prompts/list_changed") resolve();
      };
    });
    site.state.hash = "h3";
    site.state.prompts = site.state.prompts.filter((item) => item.name !== "study_site");
    await client.callTool({ name: "modx_site_info", arguments: {} });
    await changed;
    assert.deepEqual((await client.listPrompts()).prompts.map((item) => item.name), ["audit"]);
  });

  await t.test("a prompt is rendered by the site and its errors surface as MCP errors", async () => {
    const result = await client.getPrompt({ name: "audit", arguments: { focus: "ссылки" } });
    assert.equal(result.description, "Аудит.");
    assert.equal(result.messages[0].role, "user");
    assert.equal(result.messages[0].content.text, 'Аудит: {"focus":"ссылки"}');
    const sent = site.state.requests.at(-1);
    assert.deepEqual(sent.args, { name: "audit", arguments: { focus: "ссылки" } });
    assert.equal(sent.request_id, undefined);
    await assert.rejects(client.getPrompt({ name: "study_site" }), /MODX not_found \(HTTP 404\): Unknown prompt 'study_site'/);
    await assert.rejects(client.getPrompt({ name: "audit", arguments: { focus: "too long" } }), /validation_failed/);
  });

  await t.test("the guide is offered as resources", async () => {
    const { resources } = await client.listResources();
    assert.deepEqual(resources.map((item) => item.uri), ["modx-help://index", "modx-help://acl"]);
    const { contents } = await client.readResource({ uri: "modx-help://acl" });
    assert.equal(contents[0].text, "# acl");
  });
});

test("a wrong token surfaces as a clear error and the bridge still starts", async (t) => {
  const site = await mockSite();
  const client = await connect(site.url, "mcp_" + "b".repeat(64));
  t.after(async () => { await client.close(); site.server.close(); });
  await assert.rejects(client.listTools(), /MODX unauthorized \(HTTP 401\)/);
});
