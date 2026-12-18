# The targets every app shares (R-8.1). The app's Makefile includes this file;
# a target named in SNIPPET_APP_OVERRIDES before the include is left to the app,
# which then defines it without make warning about a second recipe (R-8.2).
# Written for GNU Make 3.81, the one macOS ships, and later.

# The mount, the ports and the source come from the manifest and nowhere else
# (R-8.4). PHP reads it, because every app already needs PHP: one start reads
# and checks it once and prints every value as a make assignment, joined by a
# marker no project path has, so a value with spaces stays one value. The
# recipes quote it. `provision` is a list, so a script path with spaces cannot
# be one.
#
# $(eval) reads the output as make syntax: the emitter escapes a `$` as `$$`
# and a `#` as `\#`, written with \x24, \x23 and \x5c so that make does not
# read them in this line first.
define snippet_app_newline


endef

snippet_app_manifest = $(subst __snippet_app__,$(snippet_app_newline),$(shell php -r '$$m = json_decode((string) @file_get_contents("snippet-app.json"), true); $$m = is_array($$m) ? $$m : array(); $$e = is_array($$m["wp_env"] ?? null) ? $$m["wp_env"] : array(); $$q = static fn ( string $$s ): string => str_replace( array( "\x24", "\x23" ), array( "\x24\x24", "\x5c\x23" ), $$s ); $$v = array("APP_MOUNT" => (string) ($$e["mount"] ?? ""), "APP_PORT" => (string) ($$e["port"] ?? ""), "APP_TESTS_PORT" => (string) ($$e["tests_port"] ?? ""), "APP_SOURCE" => (string) ($$m["source"] ?? ""), "APP_PROVISION" => implode(" ", (array) ($$m["provision"] ?? array()))); $$l = array(); foreach ($$v as $$n => $$x) { $$l[] = $$n . " := " . $$q($$x); } echo implode("__snippet_app__", $$l);'))

$(eval $(snippet_app_manifest))

# The Node tools, pinned here and nowhere else: ci.yml repeats the wp-env one
# and NodeToolsTest fails if they differ. Dependabot does not see npx, so
# docs/dependencias.md says how to update them. Both run on Node 22 (ADR-0008);
# the Playground CLI from 3.1.55 on asks for Node 24.
WP_ENV_VERSION := 11.3.0
PLAYGROUND_CLI_VERSION := 3.1.54

# The package by its real name: the bare `wp-env` makes npx fetch an unrelated
# package when the dependency is not installed.
WP_ENV ?= npx @wordpress/env@$(WP_ENV_VERSION)
SNIPPET_APP ?= vendor/bin/snippet-app
PHPMD_FORMAT ?= text
PHPMD_EXTRA ?=

# On a multisite network WP-CLI acts on the main site unless told otherwise:
#   make provision APP_URL=http://localhost:8888/subsitio
APP_URL ?=
WP_URL = $(if $(APP_URL),--url=$(APP_URL),)

# The app's own checks, which `check` runs before the tests. Set it before the
# include, because make reads prerequisites as it reads the rule:
#   SNIPPET_APP_CHECK = check-public check-provision test-js
SNIPPET_APP_CHECK ?=

# A subcommand of the CLI inside WordPress, from the app's mount (R-7.4).
snippet_app_wp = $(WP_ENV) run cli --env-cwd="$(APP_MOUNT)" wp $(WP_URL) eval-file $(SNIPPET_APP)

.DEFAULT_GOAL := help

# ─── Ayuda ────────────────────────────────────────────────────────────────────

# The app's Makefile comes first in MAKEFILE_LIST, so its description of a
# target it redefines wins.
ifeq ($(filter help,$(SNIPPET_APP_OVERRIDES)),)
help: ## Muestra esta ayuda
	@echo "Comandos disponibles:"
	@echo ""
	@grep -hE '^[a-zA-Z0-9_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; !seen[$$1]++ {printf "  \033[36m%-16s\033[0m %s\n", $$1, $$2}'
	@echo ""
endif

# ─── Instalación y entorno (Docker, wp-env) ───────────────────────────────────

ifeq ($(filter install,$(SNIPPET_APP_OVERRIDES)),)
install: ## Instala las dependencias de Composer y npm en el host
	composer install
	@if [ -f package-lock.json ]; then npm ci; elif [ -f package.json ]; then npm install; fi
endif

ifeq ($(filter bundle,$(SNIPPET_APP_OVERRIDES)),)
bundle: ## Genera los bundles de snippet-app.json
	$(SNIPPET_APP) bundle
endif

ifeq ($(filter check-docker,$(SNIPPET_APP_OVERRIDES)),)
check-docker:
	@docker version > /dev/null || (echo "" && echo "Error: Docker no está en marcha. Arranca Docker e inténtalo de nuevo." && echo "" && exit 1)
endif

ifeq ($(filter start-if-not-running,$(SNIPPET_APP_OVERRIDES)),)
start-if-not-running: check-docker
	@if [ "$$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:$(APP_PORT))" = "000" ]; then \
		echo "El entorno no está en marcha. Arrancando wp-env..."; \
		$(WP_ENV) start --update; \
	else \
		echo "El entorno ya está en marcha en el puerto $(APP_PORT); no se arranca de nuevo."; \
	fi
endif

# The app adds its own lines, such as its screens and demo users, with a
# double-colon rule of its own, which make runs after this one:
#   up-info::
#   	@echo "  Aplicativo:       http://localhost:$(APP_PORT)/gestion/"
up-info::
	@:

ifeq ($(filter up,$(SNIPPET_APP_OVERRIDES)),)
up: check-docker start-if-not-running ## Arranca el entorno de desarrollo y lo provisiona
	@$(MAKE) provision
	@echo ""
	@echo "Entorno listo:"
	@echo "  Sitio:            http://localhost:$(APP_PORT)"
	@echo "  Administración:   http://localhost:$(APP_PORT)/wp-admin/"
	@echo "  Entorno de tests: http://localhost:$(APP_TESTS_PORT)"
	@echo "  Credenciales:     admin / password"
	@$(MAKE) --no-print-directory up-info
endif

ifeq ($(filter down,$(SNIPPET_APP_OVERRIDES)),)
down: ## Para el entorno de desarrollo
	$(WP_ENV) stop
endif

# ─── Provisión y snippets ─────────────────────────────────────────────────────

# Only the language may fail: a script of `provision` that fails stops it.
ifeq ($(filter provision,$(SNIPPET_APP_OVERRIDES)),)
provision: ## Provisiona: idioma, bundles, snippets y los scripts de provision
	@echo "Instalando el idioma es_ES..."
	@$(WP_ENV) run cli wp $(WP_URL) language core install es_ES --activate || echo "AVISO: no se pudo instalar o activar es_ES; se continúa con el idioma disponible."
	@$(MAKE) bundle
	@$(MAKE) sync-snippets
	@for script in $(APP_PROVISION); do \
		echo "Ejecutando $$script..."; \
		$(WP_ENV) run cli wp $(WP_URL) eval-file "$(APP_MOUNT)/$$script" || exit 1; \
	done
endif

# The check runs in a request of its own: in the one that synced, the code
# just saved has not run yet (R-6.9).
ifeq ($(filter sync-snippets,$(SNIPPET_APP_OVERRIDES)),)
sync-snippets: ## Sincroniza los snippets con Code Snippets y comprueba que sobreviven
	@echo "Sincronizando snippets..."
	@$(snippet_app_wp) sync-snippets
	@$(snippet_app_wp) check-snippets
endif

ifeq ($(filter check-snippets,$(SNIPPET_APP_OVERRIDES)),)
check-snippets: start-if-not-running ## Comprueba que los snippets cargan y sobreviven al guardado
	@$(snippet_app_wp) check-snippets
endif

# Opt in before the include. A consumer that already defines check-plugin
# after the include keeps its own recipe (R-8.5).
ifneq ($(strip $(PLUGIN_CHECK_SLUG)),)
PLUGIN_CHECK_IGNORE_WARNINGS ?= 0
snippet_app_quote = '$(subst ','"'"',$(1))'
.PHONY: check-plugin
ifeq ($(filter check-plugin,$(SNIPPET_APP_OVERRIDES)),)
check-plugin: start-if-not-running bundle
	@$(WP_ENV) run cli sh $(call snippet_app_quote,$(APP_MOUNT)/vendor/ateeducacion/wp-snippet-app-kit/make/check-plugin.sh) $(call snippet_app_quote,$(APP_MOUNT)) $(call snippet_app_quote,$(PLUGIN_CHECK_SLUG)) $(call snippet_app_quote,$(PLUGIN_CHECK_IGNORE_WARNINGS)) $(call snippet_app_quote,$(APP_URL))
endif
endif

# ─── Tests ────────────────────────────────────────────────────────────────────

# PHPUnit does not load a loose file whose name is not its class, so FILE=
# becomes a filter on the class it declares; FILTER= narrows it to a method.
ifeq ($(filter test,$(SNIPPET_APP_OVERRIDES)),)
test: start-if-not-running ## Ejecuta los tests de PHPUnit (admite FILE=... y FILTER=...)
	@CMD="./vendor/bin/phpunit"; PATRON="$(FILTER)"; \
	if [ -n "$(FILE)" ]; then \
		CLASE=$$(grep -m1 -oE '^class +[A-Za-z0-9_]+' "$(FILE)" | awk '{print $$2}'); \
		test -n "$$CLASE" || { echo "No encuentro la clase de test en $(FILE)"; exit 1; }; \
		PATRON="^$$CLASE::.*$(FILTER)"; \
	fi; \
	if [ -n "$$PATRON" ]; then CMD="$$CMD --filter $$PATRON"; fi; \
	$(WP_ENV) run tests-cli --env-cwd="$(APP_MOUNT)" $$CMD --colors=always
endif

# Xdebug is only in the containers if wp-env started with it, so coverage
# restarts it with Xdebug and then without, which is faster. CI throws the
# machine away, so it does not restart.
ifeq ($(filter coverage,$(SNIPPET_APP_OVERRIDES)),)
coverage: ## Mide la cobertura del código del aplicativo (reinicia wp-env con Xdebug)
	@$(WP_ENV) start --xdebug=coverage
	@$(WP_ENV) run tests-cli --env-cwd="$(APP_MOUNT)" ./vendor/bin/phpunit \
		--coverage-filter "$(APP_SOURCE)" --coverage-text --coverage-clover coverage.xml; \
	ESTADO=$$?; \
	[ -n "$$CI" ] || $(WP_ENV) start > /dev/null; \
	exit $$ESTADO
endif

# ─── Lint y calidad de código ─────────────────────────────────────────────────

ifeq ($(filter lint,$(SNIPPET_APP_OVERRIDES)),)
lint: ## Comprueba el estilo del código con PHPCS
	./vendor/bin/phpcs
endif

# phpcbf exits with 1 when it fixed something.
ifeq ($(filter fix,$(SNIPPET_APP_OVERRIDES)),)
fix: ## Corrige automáticamente el estilo del código con PHPCBF
	./vendor/bin/phpcbf || [ $$? -eq 1 ]
endif

# error_reporting hides PHPMD's own deprecation notices on PHP 8.4 and later.
# PHPMD walks every directory it gets, following links, and applies --exclude
# file by file (PDepend's Engine.php). So it gets the top-level directories
# and files but vendor/ and the like: walking vendor/ is slow, and never ends
# when a path repository links back to the app (ADR-0012). Each --exclude is a
# pattern anchored between slashes, because PHPMD compares it with the
# absolute path.
PHPMD_PATHS ?= $(sort $(filter-out vendor/ node_modules/ wp/ .local/,$(wildcard */))) $(sort $(wildcard *.php))

ifeq ($(filter phpmd,$(SNIPPET_APP_OVERRIDES)),)
phpmd: ## Ejecuta PHP Mess Detector con las reglas de phpmd.xml
	@php -d error_reporting='E_ALL & ~E_DEPRECATED' ./vendor/bin/phpmd analyze $(PHPMD_PATHS) --format $(PHPMD_FORMAT) --ruleset phpmd.xml --exclude "*/vendor/*" --exclude "*/node_modules/*" --exclude "*/wp/*" --exclude "*/.local/*" $(PHPMD_EXTRA)
endif

ifeq ($(filter check-bundles,$(SNIPPET_APP_OVERRIDES)),)
check-bundles: ## Comprueba el manifiesto, que los bundles están al día y .wp-env.json
	$(SNIPPET_APP) check
endif

ifeq ($(filter check-kit,$(SNIPPET_APP_OVERRIDES)),)
check-kit: check-bundles ## Comprueba las referencias al kit, las skills y los bundles
	composer validate --no-check-publish --check-lock
	php vendor/ateeducacion/wp-snippet-app-kit/scripts/check-kit.php
endif

ifeq ($(filter check,$(SNIPPET_APP_OVERRIDES)),)
check: lint phpmd check-bundles $(SNIPPET_APP_CHECK) test ## Ejecuta lint, phpmd, check-bundles, las comprobaciones del aplicativo y los tests
endif

# ─── WordPress Playground (local, sin Docker) ─────────────────────────────────

ifeq ($(filter playground,$(SNIPPET_APP_OVERRIDES)),)
playground: ## Arranca WordPress Playground local (sin Docker) con el repo montado
	npx @wp-playground/cli@$(PLAYGROUND_CLI_VERSION) server \
		--blueprint=blueprint-local.json \
		--mount=".:/wordpress/$(APP_MOUNT)" \
		--mount=./scripts/mu-plugins:/wordpress/wp-content/mu-plugins \
		--login
endif

# ─── Skills de agentes ────────────────────────────────────────────────────────
#
# The canonical ones live in .agents/skills/ and .claude/skills/ holds a copy,
# not a link: links do not work on Windows without enabling them, and
# `gh skill` copies too. The CLI does the work: it copies the kit's skills into
# both folders and makes the .claude copy of the app's own equal to .agents,
# without deleting anything. `make check` checks the copies through
# `snippet-app check`; `check-skills` runs that check alone.

ifeq ($(filter skills-sync,$(SNIPPET_APP_OVERRIDES)),)
skills-sync: ## Sincroniza las skills del kit y las canónicas del aplicativo
	@$(SNIPPET_APP) skills:sync
endif

ifeq ($(filter check-skills,$(SNIPPET_APP_OVERRIDES)),)
check-skills: ## Comprueba que las copias de las skills son las canónicas
	@$(SNIPPET_APP) skills:check
endif

.PHONY: help install bundle check-docker start-if-not-running up-info up down provision sync-snippets check-snippets test coverage lint fix phpmd check-bundles check-kit check playground skills-sync check-skills
