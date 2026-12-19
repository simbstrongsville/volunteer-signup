<?php
/**
 * Updates from GitHub Releases through the normal WordPress update screens.
 *
 * The plugin header has "Update URI: https://github.com/<owner>/<repo>", so
 * WordPress never matches it against a wordpress.org plugin and instead asks
 * the update_plugins_github.com filter below. We answer with the newest
 * GitHub release, and WordPress shows it on Plugins / Dashboard > Updates,
 * with "Update now", auto-updates and bulk updates working as usual.
 *
 * Each release must carry an asset named volunteer-signup.zip (the
 * release workflow builds it). Private repo: define a read-only token in
 * wp-config.php:  define( 'VSU_GITHUB_TOKEN', 'github_pat_...' );
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'VSU_GITHUB_REPO' ) ) {
	define( 'VSU_GITHUB_REPO', 'simbstrongsville/volunteer-signup' );
}

const VSU_UPDATE_ASSET     = 'volunteer-signup.zip';
const VSU_UPDATE_TRANSIENT = 'vsu_github_release';

/** GitHub token from wp-config.php, or ''. */
function vsu_github_token() {
	return defined( 'VSU_GITHUB_TOKEN' ) ? (string) VSU_GITHUB_TOKEN : '';
}

/** Headers for GitHub API calls. */
function vsu_github_headers( $accept = 'application/vnd.github+json' ) {
	$h = array(
		'Accept'               => $accept,
		'X-GitHub-Api-Version' => '2022-11-28',
		'User-Agent'           => 'volunteer-signup-updater',
	);
	if ( vsu_github_token() ) {
		$h['Authorization'] = 'Bearer ' . vsu_github_token();
	}
	return $h;
}

/**
 * Newest published release, normalised, cached for 6 hours (1 hour after an
 * error). Returns null when there is none or GitHub can't be reached.
 *
 * @param bool $force Skip the cache.
 * @return array|null { version, tag, url, package, notes, published }
 */
function vsu_get_latest_release( $force = false ) {
	if ( ! $force ) {
		$cached = get_site_transient( VSU_UPDATE_TRANSIENT );
		if ( is_array( $cached ) ) {
			return empty( $cached['version'] ) ? null : $cached;
		}
	}

	$resp = wp_remote_get(
		'https://api.github.com/repos/' . VSU_GITHUB_REPO . '/releases/latest',
		array( 'timeout' => 10, 'headers' => vsu_github_headers() )
	);
	$code = wp_remote_retrieve_response_code( $resp );
	$body = json_decode( wp_remote_retrieve_body( $resp ), true );

	if ( is_wp_error( $resp ) || 200 !== $code || ! is_array( $body ) || empty( $body['tag_name'] ) ) {
		$err = is_wp_error( $resp ) ? $resp->get_error_message() : 'HTTP ' . $code;
		set_site_transient( VSU_UPDATE_TRANSIENT, array( 'error' => $err, 'checked' => time() ), HOUR_IN_SECONDS );
		return null;
	}

	$package = '';
	foreach ( (array) ( $body['assets'] ?? array() ) as $asset ) {
		if ( isset( $asset['name'] ) && VSU_UPDATE_ASSET === $asset['name'] ) {
			// Public repos: browser_download_url works directly. Private repos
			// need the API asset URL with a token (see vsu_updater_http_args).
			$package = vsu_github_token() ? $asset['url'] : $asset['browser_download_url'];
			break;
		}
	}

	$release = array(
		'version'   => ltrim( (string) $body['tag_name'], 'vV' ),
		'tag'       => (string) $body['tag_name'],
		'url'       => (string) ( $body['html_url'] ?? '' ),
		'package'   => $package,
		'notes'     => (string) ( $body['body'] ?? '' ),
		'published' => (string) ( $body['published_at'] ?? '' ),
		'checked'   => time(),
	);
	set_site_transient( VSU_UPDATE_TRANSIENT, $release, 6 * HOUR_IN_SECONDS );
	return $release;
}

/**
 * WordPress 5.8+ asks this for plugins whose Update URI host is github.com.
 */
add_filter( 'update_plugins_github.com', 'vsu_updater_check', 10, 3 );
function vsu_updater_check( $update, $plugin_data, $plugin_file ) {
	if ( plugin_basename( VSU_FILE ) !== $plugin_file ) {
		return $update; // Some other GitHub-hosted plugin.
	}
	$release = vsu_get_latest_release();
	if ( ! $release || '' === $release['package'] ) {
		return $update;
	}
	// Returning the current version too lets WordPress show "up to date" and
	// offer the auto-update toggle; it only offers an update when newer.
	return array(
		'id'           => 'github.com/' . VSU_GITHUB_REPO,
		'slug'         => dirname( plugin_basename( VSU_FILE ) ),
		'version'      => $release['version'],
		'url'          => $release['url'],
		'package'      => $release['package'],
		'tested'       => get_bloginfo( 'version' ),
		'requires_php' => '7.4',
	);
}

/**
 * Private repos: GitHub serves release assets from the API URL only with a
 * token and Accept: application/octet-stream. Add those to the download.
 */
add_filter( 'http_request_args', 'vsu_updater_http_args', 10, 2 );
function vsu_updater_http_args( $args, $url ) {
	if ( ! vsu_github_token() ) {
		return $args;
	}
	$prefix = 'https://api.github.com/repos/' . VSU_GITHUB_REPO . '/releases/assets/';
	if ( 0 === strpos( $url, $prefix ) ) {
		$args['headers'] = array_merge( (array) ( $args['headers'] ?? array() ), vsu_github_headers( 'application/octet-stream' ) );
	}
	return $args;
}

/**
 * The "View details" popup on the Plugins screen.
 */
add_filter( 'plugins_api', 'vsu_updater_details', 10, 3 );
function vsu_updater_details( $result, $action, $args ) {
	$slug = dirname( plugin_basename( VSU_FILE ) );
	if ( 'plugin_information' !== $action || empty( $args->slug ) || $slug !== $args->slug ) {
		return $result;
	}
	$release = vsu_get_latest_release();
	$data    = get_plugin_data( VSU_FILE, false, false );
	$notes   = $release ? $release['notes'] : '';

	return (object) array(
		'name'          => $data['Name'],
		'slug'          => $slug,
		'version'       => $release ? $release['version'] : VSU_VERSION,
		'author'        => $data['Author'],
		'homepage'      => 'https://github.com/' . VSU_GITHUB_REPO,
		'requires'      => $data['RequiresWP'],
		'requires_php'  => $data['RequiresPHP'],
		'last_updated'  => $release ? $release['published'] : '',
		'download_link' => $release ? $release['package'] : '',
		'sections'      => array(
			'description' => wpautop( esc_html( $data['Description'] ) ),
			'changelog'   => $notes ? wpautop( esc_html( $notes ) ) : '<p>See the GitHub releases page.</p>',
		),
	);
}

/**
 * "Check for updates" link on the plugin's row: clears our cache and
 * WordPress's, then sends the user to Dashboard > Updates.
 */
add_filter( 'plugin_action_links_' . plugin_basename( VSU_FILE ), 'vsu_updater_action_link' );
function vsu_updater_action_link( $links ) {
	if ( current_user_can( 'update_plugins' ) ) {
		$url     = wp_nonce_url( admin_url( 'admin-post.php?action=vsu_check_updates' ), 'vsu_check_updates' );
		$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Check for updates', 'volunteer-signup' ) . '</a>';
	}
	return $links;
}

add_action( 'admin_post_vsu_check_updates', 'vsu_updater_force_check' );
function vsu_updater_force_check() {
	if ( ! current_user_can( 'update_plugins' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to update plugins.', 'volunteer-signup' ) );
	}
	check_admin_referer( 'vsu_check_updates' );
	delete_site_transient( VSU_UPDATE_TRANSIENT );
	delete_site_transient( 'update_plugins' );
	wp_update_plugins();
	wp_safe_redirect( admin_url( 'update-core.php' ) );
	exit;
}

/** Show a GitHub error on the plugin's row so a bad token is obvious. */
add_action( 'after_plugin_row_' . plugin_basename( VSU_FILE ), 'vsu_updater_row_notice', 10, 0 );
function vsu_updater_row_notice() {
	$cached = get_site_transient( VSU_UPDATE_TRANSIENT );
	if ( ! is_array( $cached ) || empty( $cached['error'] ) || ! current_user_can( 'update_plugins' ) ) {
		return;
	}
	$hint = vsu_github_token() ? 'check VSU_GITHUB_TOKEN in wp-config.php' : 'if the repo is private, add VSU_GITHUB_TOKEN to wp-config.php';
	echo '<tr class="plugin-update-tr active"><td colspan="4" class="plugin-update colspanchange"><div class="update-message notice inline notice-warning notice-alt"><p>'
		. esc_html( sprintf( 'Could not check GitHub for updates (%s). %s.', $cached['error'], ucfirst( $hint ) ) )
		. '</p></div></td></tr>';
}
