#!/usr/bin/env node

// modx-mcp: a thin MCP bridge. Tools, their schemas and their effects are defined by the
// site (manifest action of modxMCP protocol 2); nothing about a tool lives in this client.

const { Server } = require("@modelcontextprotocol/sdk/server/index.js");
const { StdioServerTransport } = require("@modelcontextprotocol/sdk/server/stdio.js");
const {
  CallToolRequestSchema,
  ListToolsRequestSchema,
  ListResourcesRequestSchema,
  ReadResourceRequestSchema,
  ListPromptsRequestSchema,
  GetPromptRequestSchema,
} = require("@modelcontextprotocol/sdk/types.js");
const { AjvJsonSchemaValidator } = require("@modelcontextprotocol/sdk/validation/ajv");
const { randomUUID } = require("node:crypto");
const fs = require("node:fs");
const path = require("node:path");
const { ModxApiClient, ModxApiError, PROTOCOL } = require("./api.js");
const { toMcpTool, toMcpPrompt } = require("./mapping.js");

function loadLocalEnv() {
  const candidates = [path.resolve(process.cwd(), ".env"), path.resolve(__dirname, "..", ".env")];
  const loaded = new Set();
  for (const filePath of candidates) {
    if (loaded.has(filePath) || !fs.existsSync(filePath)) continue;
    loaded.add(filePath);
    for (const line of fs.readFileSync(filePath, "utf8").split(/\r?\n/)) {
      const trimmed = line.trim();
      if (!trimmed || trimmed.startsWith("#")) continue;
      const separator = trimmed.indexOf("=");
      if (separator === -1) continue;
      const key = trimmed.slice(0, separator).trim();
      const value = trimmed.slice(separator + 1).trim();
      if (key && process.env[key] === undefined) process.env[key] = value.replace(/^["']|["']$/g, "");
    }
  }
}

loadLocalEnv();

const MODX_SITE_URL = process.env.MODX_MCP_SITE_URL;
const API_TOKEN = process.env.MODX_MCP_TOKEN;
if (!MODX_SITE_URL) {
  throw new Error("MODX_MCP_SITE_URL is required, e.g. https://your-site.com/assets/components/modxmcp/api.php");
}
if (!API_TOKEN) {
  throw new Error("MODX_MCP_TOKEN is required (create a token in the MODX manager: Components > modxMCP).");
}

let pkgInfo = { name: "modx-mcp", version: "0.0.0" };
try {
  pkgInfo = require(path.resolve(__dirname, "..", "package.json"));
} catch {
  // Keep the fallback identity if package.json can't be read.
}

const HELP_URI = "modx-help://";

let server = null;
/** Current manifest: { hash, instructions, tools: Map<name, tool> }, or null until loaded. */
let manifest = null;
const schemaProvider = new AjvJsonSchemaValidator();
let validators = new Map();

// The manifest hash rides on every API response. When it changes (a group was toggled, an
// add-on installed, the token's rights changed), tell the host the tool list changed.
function noteManifestHash(hash) {
  if (!manifest || manifest.hash === hash) return;
  manifest.stale = true;
  if (server) {
    Promise.resolve(server.sendToolListChanged()).catch(() => {});
    Promise.resolve(server.sendPromptListChanged()).catch(() => {});
  }
}

const api = new ModxApiClient(MODX_SITE_URL, API_TOKEN, { sessionId: randomUUID(), onManifestHash: noteManifestHash });

// Revisions of objects this session has read or written. If the model omits
// expected_revision, the remembered one is sent, so a write made on top of a stale read is
// refused by the site instead of silently overwriting someone else's change.
const seenRevisions = new Map();
const revisionKey = (kind, id) => `${kind}:${id}`;
const keyedRevisionKey = (kind, key) => `${kind}:key:${key}`;

// An object is tracked under kind:id (integer ids) or kind:key:<key> (kinds without a numeric id).
// The argument or result field that is present decides which one.
function trackedKey(source) {
  if (typeof source.kind !== "string") return null;
  if (Number.isInteger(source.id)) return revisionKey(source.kind, source.id);
  if (typeof source.key === "string") return keyedRevisionKey(source.kind, source.key);
  return null;
}

function fileRevisionKey(source, path) {
  if (!Number.isInteger(source) || typeof path !== "string") return null;
  const relative = path.replaceAll("\\", "/").split("/").filter((part) => part && part !== ".").join("/");
  return `file:${source}:${relative}`;
}

// A file root id from modx_read_file / modx_edit_file ("s3") names media source 3.
function rootSource(root) {
  const match = typeof root === "string" ? /^s([1-9][0-9]*)$/.exec(root) : null;
  return match ? Number(match[1]) : null;
}

function rememberRevisions(tool, args, result) {
  if (result.dry_run === true) return;
  if (tool.action === "undo" && result.performed === true) {
    seenRevisions.clear();   // an undo moves any number of objects to older states
    return;
  }
  if (tool.action === "invoke") {
    if (args.op === "rename" && result.renamed && result.changeset_id != null) {
      // The response names the renamed object, but not every object or static file it rewrote.
      seenRevisions.clear();
    } else if (args.op === "apply_draft" && result.applied === true) {
      for (const id of [result.original_id, result.draft_id]) {
        if (Number.isInteger(id)) seenRevisions.delete(revisionKey("resource", id));
      }
    }
  }
  if ((tool.action === "bulk_resources" || tool.action === "replace") && Array.isArray(result.objects)) {
    for (const object of result.objects) {
      const key = trackedKey(tool.action === "bulk_resources" ? { ...object, kind: "resource" } : object);
      if (!key) continue;
      if (typeof object.revision === "string") seenRevisions.set(key, object.revision);
      else seenRevisions.delete(key);
    }
  }
  const fileSource = Number.isInteger(args.source) ? args.source : (rootSource(args.root) ?? rootSource(result.root));
  if (fileSource !== null) {
    const files = tool.action === "read_file" || tool.action === "edit_file" ? [result] : result.files;
    if (Array.isArray(files)) {
      for (const file of files) {
        const key = fileRevisionKey(fileSource, file.path);
        if (!key) continue;
        if (typeof file.revision === "string") seenRevisions.set(key, file.revision);
        else if (file.op === "delete") seenRevisions.delete(key);
      }
    }
  }
  const tracked = trackedKey(result);
  if (tracked === null) return;
  if (result.deleted === true || typeof result.revision !== "string") seenRevisions.delete(tracked);
  else seenRevisions.set(tracked, result.revision);
}

function validManifestTool(tool) {
  return tool && typeof tool === "object"
    && typeof tool.name === "string" && /^[a-z][a-z0-9_]{0,63}$/.test(tool.name)
    && typeof tool.action === "string" && /^[a-z][a-z0-9_]{0,63}$/.test(tool.action)
    && typeof tool.description === "string"
    && tool.inputSchema && tool.inputSchema.type === "object"
    && tool.outputSchema && tool.outputSchema.type === "object"
    && tool.effect && typeof tool.effect === "object";
}

function validManifestPrompt(prompt) {
  return prompt && typeof prompt === "object"
    && typeof prompt.name === "string" && /^[a-z][a-z0-9_]{0,63}$/.test(prompt.name)
    && typeof prompt.description === "string"
    && (prompt.title === undefined || typeof prompt.title === "string")
    && Array.isArray(prompt.arguments ?? [])
    && (prompt.arguments ?? []).every((argument) => argument && typeof argument.name === "string");
}

async function loadManifest(context = {}) {
  const { result } = await api.call("manifest", {}, context);
  if (result.protocol !== PROTOCOL) {
    throw new ModxApiError(`The site speaks modxMCP protocol ${result.protocol}; this client speaks ${PROTOCOL}. Update whichever is behind.`, undefined, "unsupported_protocol");
  }
  if (typeof result.hash !== "string" || !Array.isArray(result.tools) || !result.tools.every(validManifestTool)) {
    throw new ModxApiError("Endpoint returned an invalid manifest.", undefined, "invalid_response");
  }
  // Sites older than the scenarios send no prompts.
  const prompts = result.prompts ?? [];
  if (!Array.isArray(prompts) || !prompts.every(validManifestPrompt)) {
    throw new ModxApiError("Endpoint returned an invalid manifest.", undefined, "invalid_response");
  }
  manifest = {
    hash: result.hash,
    instructions: typeof result.instructions === "string" ? result.instructions : undefined,
    tools: new Map(result.tools.map((tool) => [tool.name, { ...tool, mcp: toMcpTool(tool) }])),
    prompts: prompts.map(toMcpPrompt),
    stale: false,
  };
  validators = new Map();
  return manifest;
}

async function currentManifest(context) {
  return manifest && !manifest.stale ? manifest : loadManifest(context);
}

function validator(kind, tool) {
  const key = `${kind}:${tool.name}`;
  let validate = validators.get(key);
  if (!validate) {
    validate = schemaProvider.getValidator(kind === "in" ? tool.mcp.inputSchema : tool.mcp.outputSchema);
    validators.set(key, validate);
  }
  return validate;
}

function resultContent(text, warnings = []) {
  const content = [{ type: "text", text }];
  if (warnings.length) content.push({ type: "text", text: `Warnings:\n- ${warnings.join("\n- ")}` });
  return content;
}

async function callTool(request, extra) {
  let requestId;
  let meta;
  try {
    const { name } = request.params;
    let tool = (await currentManifest({ signal: extra.signal })).tools.get(name);
    if (!tool) tool = (await loadManifest({ signal: extra.signal })).tools.get(name);
    if (!tool) throw new Error(`Tool ${name} is not available for this token. See modx_capabilities for the reason.`);

    const supplied = request.params.arguments ?? {};
    if (!supplied || typeof supplied !== "object" || Array.isArray(supplied)) throw new Error("Tool arguments must be an object.");
    const input = validator("in", tool)(supplied);
    if (!input.valid) throw new Error(`Invalid arguments: ${input.errorMessage}`);

    const args = { ...supplied };
    const write = tool.effect.read_only !== true;
    if (write) {
      requestId = args._request_id || randomUUID();
      delete args._request_id;
    }
    const tracked = write && tool.inputSchema.properties?.expected_revision
      ? (tool.action === "write_file" || tool.action === "edit_file"
        ? fileRevisionKey(Number.isInteger(args.source) ? args.source : rootSource(args.root), args.path) : trackedKey(args)) : null;
    if (tracked && args.expected_revision === undefined && seenRevisions.has(tracked)) {
      args.expected_revision = seenRevisions.get(tracked);
    }
    let result;
    try {
      ({ result, meta } = await api.call(tool.action, args, { requestId, signal: extra.signal }));
    } catch (error) {
      // After a conflict the remembered revision is known to be stale; the next read replaces it.
      if (tracked && error.errorCode === "revision_conflict") seenRevisions.delete(tracked);
      throw error;
    }
    const output = validator("out", tool)(result);
    if (!output.valid) {
      const hint = requestId ? ` The action may have completed; check modx_request_status for request_id=${requestId}.` : "";
      throw new Error(`Unexpected tool result: ${output.errorMessage}.${hint}`);
    }
    rememberRevisions(tool, args, result);
    return {
      content: resultContent(JSON.stringify(result), meta.warnings),
      structuredContent: result,
      ...(requestId ? { _meta: { request_id: requestId } } : {}),
    };
  } catch (error) {
    return {
      content: resultContent(`Error: ${error.message || "Tool request failed."}`, error.warnings ?? meta?.warnings),
      isError: true,
      ...(requestId ? { _meta: { request_id: requestId } } : {}),
    };
  }
}

// The built-in guide is also offered as MCP resources, for hosts that browse them.
async function listResources(extra) {
  const current = await currentManifest({ signal: extra.signal });
  if (!current.tools.has("modx_help")) return { resources: [] };
  const { result } = await api.call("help", {}, { signal: extra.signal });
  const topics = Array.isArray(result.topics) ? result.topics.filter((topic) => typeof topic === "string") : [];
  return {
    resources: topics.map((topic) => ({
      uri: HELP_URI + topic,
      name: `modxMCP guide: ${topic}`,
      mimeType: "text/markdown",
    })),
  };
}

async function readResource(request, extra) {
  const uri = String(request.params.uri);
  const topic = uri.startsWith(HELP_URI) ? uri.slice(HELP_URI.length) : "";
  if (!/^[a-z0-9_]{1,64}$/.test(topic)) throw new Error(`Unknown resource: ${uri}`);
  const { result } = await api.call("help", { topic }, { signal: extra.signal });
  return { contents: [{ uri, mimeType: "text/markdown", text: String(result.content ?? "") }] };
}

async function getPrompt(request, extra) {
  const { name } = request.params;
  const supplied = request.params.arguments ?? {};
  const { result } = await api.call("prompt", { name, arguments: supplied }, { signal: extra.signal });
  return { description: result.description, messages: result.messages };
}

async function main() {
  // Load the manifest first so the host gets the site's own instructions. A site that is
  // down now must not prevent the bridge from starting; the next tools/list retries.
  try {
    await loadManifest();
  } catch (error) {
    console.error(`modx-mcp: cannot load the tool manifest yet: ${error.message}`);
  }
  server = new Server(
    { name: pkgInfo.name || "modx-mcp", version: pkgInfo.version || "0.0.0" },
    {
      capabilities: { tools: { listChanged: true }, resources: {}, prompts: { listChanged: true } },
      ...(manifest?.instructions ? { instructions: manifest.instructions } : {}),
    },
  );
  server.setRequestHandler(ListToolsRequestSchema, async (_request, extra) => {
    const current = await loadManifest({ signal: extra.signal });
    return { tools: [...current.tools.values()].map((tool) => tool.mcp) };
  });
  server.setRequestHandler(ListPromptsRequestSchema, async (_request, extra) => {
    const current = await loadManifest({ signal: extra.signal });
    return { prompts: current.prompts };
  });
  server.setRequestHandler(GetPromptRequestSchema, getPrompt);
  server.setRequestHandler(CallToolRequestSchema, callTool);
  server.setRequestHandler(ListResourcesRequestSchema, (_request, extra) => listResources(extra));
  server.setRequestHandler(ReadResourceRequestSchema, readResource);
  await server.connect(new StdioServerTransport());
  console.error("modx-mcp started.");
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
