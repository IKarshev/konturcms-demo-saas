#!/bin/sh
set -e

if [ "$1" = 'frankenphp' ] || [ "$1" = 'php' ] || [ "$1" = 'bin/console' ] || [ "$1" = 'supervisord' ]; then

	if [ "$(id -u)" -eq 0 ] && [ -n "${SAAS_UID:-}" ] && [ -n "${SAAS_GID:-}" ]; then
		mkdir -p vendor
		find vendor \( ! -uid "$SAAS_UID" -o ! -gid "$SAAS_GID" \) \
			-exec chown -h "$SAAS_UID:$SAAS_GID" {} +

		if [ ! -f vendor/autoload.php ]; then
			(
				COMPOSER_HOME=$(mktemp -d)
				export COMPOSER_HOME
				trap 'rm -rf "$COMPOSER_HOME"' EXIT
				chown "$SAAS_UID:$SAAS_GID" "$COMPOSER_HOME"
				setpriv --reuid="$SAAS_UID" --regid="$SAAS_GID" --clear-groups \
					composer install --prefer-dist --no-progress --no-interaction --no-scripts
			)
			# Symfony scripts write to the runtime cache and public directories.
			composer run-script post-install-cmd --no-interaction
		fi
	elif [ ! -f vendor/autoload.php ]; then
		composer install --prefer-dist --no-progress --no-interaction
	fi

	if [ "$1" = 'supervisord' ]; then
		# Workers run without debug and the compiled container survives in /app/var.
		php bin/console cache:clear --no-debug --no-interaction
	fi

	# Display information about the current project
	# Or about an error in project initialization
	php bin/console -V

	if grep -q ^DATABASE_URL= .env; then
		echo 'Waiting for database to be ready...'
		ATTEMPTS_LEFT_TO_REACH_DATABASE=60
		until [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ] || DATABASE_ERROR=$(php bin/console dbal:run-sql -q "SELECT 1" 2>&1); do
			if [ $? -eq 255 ]; then
				# If the Doctrine command exits with 255, an unrecoverable error occurred
				ATTEMPTS_LEFT_TO_REACH_DATABASE=0
				break
			fi
			sleep 1
			ATTEMPTS_LEFT_TO_REACH_DATABASE=$((ATTEMPTS_LEFT_TO_REACH_DATABASE - 1))
			echo "Still waiting for database to be ready... Or maybe the database is not reachable. $ATTEMPTS_LEFT_TO_REACH_DATABASE attempts left."
		done

		if [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ]; then
			echo 'The database is not up or not reachable:'
			echo "$DATABASE_ERROR"
			exit 1
		else
			echo 'The database is now ready and reachable'
		fi

		if find ./migrations -iname '*.php' -print -quit | grep --quiet .; then
			php bin/console doctrine:migrations:migrate --no-interaction --all-or-nothing
		fi
	fi

	echo 'PHP app ready!'
fi

exec docker-php-entrypoint "$@"
