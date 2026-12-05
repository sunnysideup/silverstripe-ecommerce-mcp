# MCP Server for Ecommerce

[![Build Status](https://travis-ci.org/sunnysideup/silverstripe-ecommerce-mcp.svg?branch=master)](https://travis-ci.org/sunnysideup/silverstripe-ecommerce-mcp)
[![Scrutinizer Code Quality](https://scrutinizer-ci.com/g/sunnysideup/silverstripe-ecommerce-mcp/badges/quality-score.png?b=master)](https://scrutinizer-ci.com/g/sunnysideup/silverstripe-ecommerce-mcp/?branch=master)
[![codecov.io](https://codecov.io/github/sunnysideup/silverstripe-ecommerce-mcp/coverage.svg?branch=master)](https://codecov.io/github/sunnysideup/silverstripe-ecommerce-mcp?branch=master)

[![Latest Stable Version](https://poser.pugx.org/sunnysideup/ecommerce-mcp/version)](https://packagist.org/packages/sunnysideup/ecommerce-mcp)
[![License](https://poser.pugx.org/sunnysideup/ecommerce-mcp/license)](https://packagist.org/packages/sunnysideup/ecommerce-mcp)
[![Monthly Downloads](https://poser.pugx.org/sunnysideup/ecommerce-mcp/d/monthly)](https://packagist.org/packages/sunnysideup/ecommerce-mcp)

## TL;DR

A stateless MCP endpoint that lets AI agents query your product catalogue
instead of downloading a 6MB feed.

Implements the **Streamable HTTP** transport, **2026-07-28** revision: no
`initialize` handshake, no `Mcp-Session-Id`, every request self-contained.
That maps exactly onto PHP-FPM's process-per-request model, so this runs
behind a plain round-robin load balancer with no sticky sessions and no
shared session store.

### Classes

```
McpController       Transport: JSON-RPC, header validation, dispatch
ToolProvider        Interface for anything exposing tools
ToolRegistry        Tool definitions + tools/call routing
JsonRpcException    Error carrying both a JSON-RPC code and HTTP status
CatalogueTools      The four catalogue tools
```

Drop `src/` and `_config/` into your `app/` directory, then
`vendor/bin/sake dev/build flush=1`.

### Search performance

`searchProducts()` ships with `PartialMatch`, which compiles to
`LIKE '%term%'` and cannot use an index. It is there so the module runs
out of the box, not because it is correct. Before you put this in front of
real traffic, replace the filter block with a call into whatever you already
run:

- **MySQL fulltext** — add a `FULLTEXT` index and use a raw `WHERE MATCH()
  … AGAINST()` via `->where()`.
- **Solr / Elastic** — query the index, collect IDs, then
  `Product::get()->byIDs($ids)` and re-sort to the index's relevance order.

The rest of the tool (filters, ceilings, response shaping) is unaffected.

### Testing it

The transport is plain HTTP, so curl is enough. Note that `Mcp-Method` and
`Mcp-Name` are mandatory and are validated against the body — a mismatch
returns `400` with JSON-RPC code `-32020`.

```bash
# Capability discovery (replaces the old initialize handshake)
curl -sS https://example.com/mcp \
  -H 'Content-Type: application/json' \
  -H 'MCP-Protocol-Version: 2026-07-28' \
  -H 'Mcp-Method: server/discover' \
  -d '{"jsonrpc":"2.0","id":1,"method":"server/discover","params":{}}' | jq

# List tools
curl -sS https://example.com/mcp \
  -H 'Content-Type: application/json' \
  -H 'MCP-Protocol-Version: 2026-07-28' \
  -H 'Mcp-Method: tools/list' \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/list","params":{}}' | jq

# Call a tool
curl -sS https://example.com/mcp \
  -H 'Content-Type: application/json' \
  -H 'MCP-Protocol-Version: 2026-07-28' \
  -H 'Mcp-Method: tools/call' \
  -H 'Mcp-Name: search_products' \
  -d '{
        "jsonrpc":"2.0","id":3,"method":"tools/call",
        "params":{
          "name":"search_products",
          "arguments":{"query":"merino","in_stock_only":true,"limit":5},
          "_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28"}
        }
      }' | jq
```

### Deployment notes

**nginx.** Rate-limit the endpoint. An unauthenticated search API is a gift
to competitor price-scrapers.

```nginx
limit_req_zone $binary_remote_addr zone=mcp:10m rate=30r/m;

location = /mcp {
    limit_req zone=mcp burst=10 nodelay;
    try_files $uri /index?$query_string;
}
```

**Auth.** A public catalogue is public data, so this ships unauthenticated,
which saves an enormous amount of work. The moment you add cart or order
tools that changes: the 2026-07-28 revision formally positions MCP servers
as OAuth 2.1 resource servers, and you will need to implement that properly
rather than bolting on an API key.

**Origins.** `allowed_origins` is empty-by-default, which permits everything.
Populate it if you care about DNS-rebinding protection; requests with no
`Origin` header at all (ordinary server-to-server agent traffic) always pass.

### Getting discovered

Building it is half the job.

1. List the server in the MCP Registry.
2. Reference the endpoint in `llms.txt`:
   `- [Product catalogue MCP server](https://example.com/mcp): search products, check stock`
3. Keep the JSON-LD `Product`/`Offer` markup on your PDPs. Most agents still
   crawl HTML directly and will never call this endpoint.

### If you would rather not own the transport

`McpController` is ~250 lines of protocol plumbing. Two PHP SDKs will do it
for you:

- `mcp/sdk` — the official PHP SDK, a PHP Foundation / Symfony
  collaboration. Framework-agnostic, still marked experimental pre-1.0.
- `logiscape/mcp-sdk-php` v2 — day-one 2026-07-28 support with automatic
  version negotiation back to 2024-11-05, so one codebase serves clients on
  old and new revisions.

If you swap one in, `CatalogueTools` carries over unchanged — that is why
the tools are isolated behind `ToolProvider`. Verify the current release on
Packagist first; this ecosystem is moving weekly.

### configuration

Here is how to config the `CatalogueTools` class.

```yml
Sunnysideup\EcommerceMCP\Tools\CatalogueTools:
  category_ttl_ms: 3600000 #how long before categories are stale

  product_class: Sunnysideup\Ecommerce\Pages\Product
  category_class: Sunnysideup\Ecommerce\Pages\ProductGroup
  

```

### Outstanding issues (Silverstripe 6 review)

- `src/Tasks/McpTestTask.php`: still echoes raw HTML instead of using `PolyOutput::writeForHtml()`; test in the SS6 task runner (minor; output is escaped and the task is admin-only).
- `composer.json`: `silverstripe/admin` is not used by any code; confirm it is intended (minor).

## Requirements

See [composer.json](composer.json) for details.

### Suggested modules

See [composer.json](composer.json) for details.

## Installation

```shell
composer require sunnysideup/ecommerce-mcp
```

### Configuration

In the `_config` folder you will find the `ecommerce-mcp.yml.example`
file that shows options for the configuration of this module.

We recommend that you:

1. copy these `ecommerce-mcp.yml.example` files into your
   `app/_config` folder (where available - otherwise search for `private static $` in the module to see what can be configured)
2. remove the .example extension,
3. delete the lines you do not care about, and
4. adjust the configurations that you would like to use.

## Contributing

We welcome any contributions.
See [CONTRIBUTING.md](CONTRIBUTING.md) for more details.

## Paid assistance

You can pay us to create an improved / adapted version of this module for your own projects.
Please contact us if you like to find out more: [www.sunnysideup.co.nz](https://www.sunnysideup.co.nz).
For example, we can write tests for this module.

## Author

Sunny Side Up Ltd.

## Looking for Silverstripe Modules?

To find other modules, please visit [ssmods.com](https://ssmods.com/).
