#!/bin/sh
# Prints the WordPress auth cookies of user 1 as JSON. DigiCommerce replaces wp-login.php, so scripts log in with cookies.
# Usage: COOKIES="$(docs/tools/cookies.sh)"
docker exec "${WP_CLI_CONTAINER:-wp-env-digicommerce-138356ea-cli-1}" wp eval '$e = time() + 86400; echo json_encode( array( AUTH_COOKIE => wp_generate_auth_cookie( 1, $e, "auth" ), LOGGED_IN_COOKIE => wp_generate_auth_cookie( 1, $e, "logged_in" ) ) );' 2>/dev/null
