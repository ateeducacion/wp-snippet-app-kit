PLUGIN_CHECK_SLUG = aci-test

# Makefile del aplicativo. Los objetivos comunes vienen del kit, en
# vendor/ateeducacion/wp-snippet-app-kit/make/common.mk, y `make help` los
# lista. El montaje y los puertos de wp-env salen de snippet-app.json.
#
# Para redefinir un objetivo del kit, nómbrelo en SNIPPET_APP_OVERRIDES y
# escriba su receta después del include. SNIPPET_APP_CHECK son los objetivos
# propios que `make check` lanza antes de los tests.

SNIPPET_APP_OVERRIDES =
SNIPPET_APP_CHECK =

include vendor/ateeducacion/wp-snippet-app-kit/make/common.mk

# Desde un clon limpio, sin vendor/, make instala las dependencias, rehace este
# include y vuelve a empezar.
vendor/ateeducacion/wp-snippet-app-kit/make/common.mk:
	composer install

.PHONY: check-wp-env
check-wp-env: check-plugin check-snippets
