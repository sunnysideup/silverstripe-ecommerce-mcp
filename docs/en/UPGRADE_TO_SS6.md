# Upgrade to Silverstripe CMS 6

## Requirements

⚠️ **BREAKING CHANGE:** Update the module constraints in `composer.json`:

- `silverstripe/framework`: `^5.0` → `^6.0`
- `silverstripe/admin`: `^2.0` → `^3.0`
- `sunnysideup/sswebpack_engine_only` (dev): `5.x-dev` → `dev-main`
- `phpunit/phpunit` (dev) is removed. Rely on the version provided by the SS6 framework or recipe.

**🚨 CRITICAL REVIEW REQUIRED: The module uses `sunnysideup/ecommerce` and `silverstripe/versioned` classes but requires neither in `composer.json`. Add SS6-compatible constraints for both once known.**

**🚨 CRITICAL REVIEW REQUIRED: `silverstripe/admin ^3.0` is not used by any code in the module. Confirm it is still needed, or remove it.**

**🚨 CRITICAL REVIEW REQUIRED: `sunnysideup/sswebpack_engine_only` now points at `dev-main`, an unstable branch. Pin it to a tagged release when one is available.**

## BuildTask API changes

SS6 replaces the `run($request)` task API with Symfony Console-style commands, using `execute()`. Both tasks in the module have been migrated.

⚠️ **BREAKING CHANGE:** For every `BuildTask` subclass, including your own subclasses and extensions of the tasks below:

- Replace `private static $segment` with `private static string $commandName`.
- Replace `public function run($request)` with `protected function execute(InputInterface $input, PolyOutput $output): int`, and return `Command::SUCCESS` (or `Command::FAILURE`).
- Type `$title` as `protected string $title`.
- Make `$description` static and typed: `protected static string $description`.
- Replace `DB::alteration_message()` with `$output->writeln()`.
- Replace `$request->getVar('x')` with CLI options. Declare them in `getOptions()` and read them with `$input->getOption('x')`.

Anything that reads `Config::inst()->get(static::class, 'segment')` must now read `commandName`.

### `PruneMcpRequestLogsTask` (`prune-mcp-request-logs`)

⚠️ **BREAKING CHANGE:** The `days` override is now a CLI option: `--days=N`. The `?days=N` query string is no longer read. Update any cron jobs or scripts that call the task with `?days=N`.

The task description text still refers to `?days=N`. Update it to `--days=N`.

### `McpTestTask` (`mcp-test`)

- The request is now read from the current controller (`Controller::curr()->getRequest()`), falling back to an empty `GET /` request when no controller exists. Request variables are not read from the CLI input.

**🚨 CRITICAL REVIEW REQUIRED: `McpTestTask` still echoes raw HTML directly instead of writing to `PolyOutput`. Move it to `PolyOutput::writeForHtml()` and test it in the SS6 task runner. Check that the interactive form and the CLI output both work.**

## Housekeeping

- `.agents/` is now git-ignored.
- `.editorconfig` sets `composer.json` indentation to 2 spaces.
