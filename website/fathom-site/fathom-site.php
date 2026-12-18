<?php
/**
 * Plugin Name: Fathom: Deep Station website
 * Description: The website for Fathom: Deep Station, a ModuleFest game. Renders the home, privacy policy, support and delete-your-data pages on fathom.modulefest.app only.
 * Version: 1.0.2
 * Author: ModuleFest
 * Requires PHP: 7.4
 * License: Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FATHOM_SITE_VER', '1.0.2' );
define( 'FATHOM_SITE_HOST', 'fathom.modulefest.app' );

/** True when the current site is the Fathom site (so a network activation is harmless elsewhere). */
function fathom_site_is_mine() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	return is_string( $host ) && strtolower( $host ) === FATHOM_SITE_HOST;
}

function fathom_site_asset( $path ) {
	return plugins_url( 'assets/' . $path, __FILE__ ) . '?v=' . FATHOM_SITE_VER;
}

/** Store links: empty until the listings are live. Set them under Settings > Fathom website. */
function fathom_site_store_urls() {
	return array(
		'ios'  => esc_url_raw( (string) get_option( 'fathom_site_ios_url', '' ) ),
		'play' => esc_url_raw( (string) get_option( 'fathom_site_play_url', '' ) ),
	);
}

/* ------------------------------------------------------------- crawling */

// Search engines may crawl the Fathom site even if the subsite is set to "discourage search engines".
add_filter( 'pre_option_blog_public', function ( $v ) {
	return fathom_site_is_mine() ? '1' : $v;
} );
add_filter( 'robots_txt', function ( $out, $public ) {
	if ( ! fathom_site_is_mine() ) {
		return $out;
	}
	return "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nSitemap: " . home_url( '/sitemap.xml' ) . "\n";
}, 99, 2 );
add_action( 'init', function () {
	if ( ! fathom_site_is_mine() ) {
		return;
	}
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/', PHP_URL_PATH ), '/' );
	if ( 'robots.txt' === $path ) {
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo apply_filters( 'robots_txt', '', '1' ); // phpcs:ignore
		exit;
	}
	if ( 'sitemap.xml' === $path || 'wp-sitemap.xml' === $path ) {
		header( 'Content-Type: application/xml; charset=utf-8' );
		header_remove( 'X-Robots-Tag' );
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
		foreach ( array( '/', '/support/', '/privacy-policy/', '/delete-account/' ) as $u ) {
			echo '<url><loc>' . esc_url( home_url( $u ) ) . '</loc><lastmod>' . esc_html( gmdate( 'Y-m-d', filemtime( __FILE__ ) ) ) . '</lastmod></url>';
		}
		echo '</urlset>';
		exit;
	}
}, 0 );

/* ------------------------------------------------------------------ routing */

add_action( 'template_redirect', 'fathom_site_route', 0 );
function fathom_site_route() {
	if ( ! fathom_site_is_mine() || is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_robots() ) {
		return;
	}
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/', PHP_URL_PATH ), '/' );
	$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( $home && strpos( $path, $home ) === 0 ) {
		$path = trim( substr( $path, strlen( $home ) ), '/' );
	}
	$pages = array(
		''               => 'home',
		'privacy-policy' => 'privacy',
		'privacy'        => 'privacy',
		'support'        => 'support',
		'contact'        => 'support',
		'delete-account' => 'delete',
	);
	if ( in_array( $path, array( 'privacy', 'contact' ), true ) ) {
		wp_safe_redirect( home_url( '/' . ( 'privacy' === $path ? 'privacy-policy' : 'support' ) . '/' ), 301 );
		exit;
	}
	$page = isset( $pages[ $path ] ) ? $pages[ $path ] : '404';
	$notice = null;
	if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) && in_array( $page, array( 'support', 'delete' ), true ) ) {
		$notice = fathom_site_handle_form( $page );
	}
	status_header( '404' === $page ? 404 : 200 );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header_remove( 'X-Robots-Tag' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	fathom_site_render( $page, $notice );
	exit;
}

/* -------------------------------------------------------------------- forms */

function fathom_site_handle_form( $kind ) {
	$nonce = isset( $_POST['_fathom'] ) ? sanitize_text_field( wp_unslash( $_POST['_fathom'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'fathom_' . $kind ) ) {
		return array( 'err', 'That form had expired. Please try again.' );
	}
	if ( ! empty( $_POST['website'] ) ) { // honeypot.
		return array( 'ok', 'Thanks, your message has been sent.' );
	}
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	$rk   = 'fathom_rl_' . md5( wp_salt() . $ip );
	$hits = (int) get_transient( $rk );
	if ( $hits >= 5 ) {
		return array( 'err', 'Too many messages from here in the last hour. Please try again later.' );
	}
	$name  = sanitize_text_field( wp_unslash( isset( $_POST['name'] ) ? $_POST['name'] : '' ) );
	$email = sanitize_email( wp_unslash( isset( $_POST['email'] ) ? $_POST['email'] : '' ) );
	$topic = sanitize_text_field( wp_unslash( isset( $_POST['topic'] ) ? $_POST['topic'] : '' ) );
	$dev   = sanitize_text_field( wp_unslash( isset( $_POST['device'] ) ? $_POST['device'] : '' ) );
	$text  = sanitize_textarea_field( wp_unslash( isset( $_POST['message'] ) ? $_POST['message'] : '' ) );
	$name  = mb_substr( $name, 0, 60 );
	$topic = mb_substr( $topic, 0, 40 );
	$dev   = mb_substr( $dev, 0, 80 );
	$text  = mb_substr( $text, 0, 3000 );
	if ( ! is_email( $email ) ) {
		return array( 'err', 'Please enter a valid email address so we can reply.' );
	}
	if ( 'support' === $kind && strlen( trim( $text ) ) < 5 ) {
		return array( 'err', 'Please tell us a little about what you need.' );
	}
	set_transient( $rk, $hits + 1, HOUR_IN_SECONDS );

	$entry = array(
		't'     => time(),
		'kind'  => $kind,
		'name'  => $name,
		'email' => $email,
		'topic' => 'delete' === $kind ? 'Delete my data' : $topic,
		'dev'   => $dev,
		'text'  => $text,
	);
	$inbox = get_option( 'fathom_site_inbox', array() );
	if ( ! is_array( $inbox ) ) {
		$inbox = array();
	}
	array_unshift( $inbox, $entry );
	$inbox = array_slice( $inbox, 0, 300 );
	update_option( 'fathom_site_inbox', $inbox, false );

	$to      = get_option( 'admin_email' );
	$subject = '[Fathom] ' . ( 'delete' === $kind ? 'Data deletion request' : 'Support: ' . ( $topic ? $topic : 'message' ) );
	$body    = "Name: {$name}\nEmail: {$email}\n" . ( $dev ? "Device: {$dev}\n" : '' ) . ( $topic ? "Topic: {$entry['topic']}\n" : '' ) . "\n{$text}\n\n(Also saved under Settings > Fathom website.)";
	$headers = array( 'Reply-To: ' . ( $name ? str_replace( array( "\r", "\n", '<', '>', '"' ), '', $name ) . ' ' : '' ) . '<' . $email . '>' );
	if ( $to ) {
		wp_mail( $to, $subject, $body, $headers );
	}
	if ( 'delete' === $kind ) {
		return array( 'ok', 'Thanks. We have your request and will confirm by email within 30 days.' );
	}
	return array( 'ok', 'Thanks, your message has been sent. We usually reply within a few working days.' );
}

/* -------------------------------------------------------------------- admin */

add_action( 'admin_menu', function () {
	if ( ! fathom_site_is_mine() ) {
		return;
	}
	add_options_page( 'Fathom website', 'Fathom website', 'manage_options', 'fathom-site', 'fathom_site_admin' );
} );
add_action( 'admin_init', function () {
	register_setting( 'fathom_site', 'fathom_site_ios_url', array( 'type' => 'string', 'sanitize_callback' => 'esc_url_raw' ) );
	register_setting( 'fathom_site', 'fathom_site_play_url', array( 'type' => 'string', 'sanitize_callback' => 'esc_url_raw' ) );
} );
function fathom_site_admin() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$inbox = get_option( 'fathom_site_inbox', array() );
	echo '<div class="wrap"><h1>Fathom website</h1><form method="post" action="options.php">';
	settings_fields( 'fathom_site' );
	echo '<h2>Store links</h2><p>Leave blank while the listings are not live: the site shows "Coming soon" badges. Once a link is set, its badge becomes a real link.</p><table class="form-table">';
	echo '<tr><th><label for="fsi">App Store URL</label></th><td><input class="regular-text" id="fsi" name="fathom_site_ios_url" value="' . esc_attr( get_option( 'fathom_site_ios_url', '' ) ) . '" placeholder="https://apps.apple.com/app/id..."></td></tr>';
	echo '<tr><th><label for="fsp">Google Play URL</label></th><td><input class="regular-text" id="fsp" name="fathom_site_play_url" value="' . esc_attr( get_option( 'fathom_site_play_url', '' ) ) . '" placeholder="https://play.google.com/store/apps/details?id=uk.modulefest.fathom"></td></tr>';
	echo '</table>';
	submit_button();
	echo '</form><h2>Messages (' . count( (array) $inbox ) . ')</h2><table class="widefat striped"><thead><tr><th>When</th><th>Type</th><th>Name</th><th>Email</th><th>Device</th><th>Message</th></tr></thead><tbody>';
	foreach ( (array) $inbox as $m ) {
		echo '<tr><td>' . esc_html( wp_date( 'j M Y H:i', (int) $m['t'] ) ) . '</td><td>' . esc_html( $m['topic'] ) . '</td><td>' . esc_html( $m['name'] ) . '</td><td><a href="mailto:' . esc_attr( $m['email'] ) . '">' . esc_html( $m['email'] ) . '</a></td><td>' . esc_html( $m['dev'] ) . '</td><td style="white-space:pre-wrap">' . esc_html( $m['text'] ) . '</td></tr>';
	}
	if ( ! $inbox ) {
		echo '<tr><td colspan="6">No messages yet.</td></tr>';
	}
	echo '</tbody></table></div>';
}

/* ------------------------------------------------------------------- render */

function fathom_site_badges() {
	$u   = fathom_site_store_urls();
	$out = '<div class="badges">';
	foreach ( array(
		'ios'  => array( 'badge-app-store.png', 'Download on the App Store', 240 ),
		'play' => array( 'badge-google-play.png', 'Get it on Google Play', 283 ),
	) as $k => $b ) {
		$img = '<img src="' . esc_url( fathom_site_asset( 'img/' . $b[0] ) ) . '" alt="' . esc_attr( $b[1] . ( $u[ $k ] ? '' : ' (coming soon)' ) ) . '" width="' . (int) ( $b[2] * 56 / 84 ) . '" height="56">';
		$out .= $u[ $k ] ? '<a class="badge" href="' . esc_url( $u[ $k ] ) . '" rel="noopener">' . $img . '</a>' : '<span class="badge soon">' . $img . '</span>';
	}
	return $out . '</div>';
}

function fathom_site_head( $title, $desc, $page ) {
	$url = home_url( 'home' === $page ? '/' : '/' . ( 'privacy' === $page ? 'privacy-policy' : ( 'delete' === $page ? 'delete-account' : $page ) ) . '/' );
	?><!DOCTYPE html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<script>document.documentElement.classList.add('js')</script>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?php echo esc_html( $title ); ?></title>
<meta name="description" content="<?php echo esc_attr( $desc ); ?>">
<meta name="robots" content="<?php echo '404' === $page ? 'noindex' : 'index, follow, max-image-preview:large'; ?>">
<meta name="theme-color" content="#041220">
<link rel="canonical" href="<?php echo esc_url( $url ); ?>">
<link rel="icon" href="<?php echo esc_url( fathom_site_asset( 'icons/favicon-32.png' ) ); ?>" sizes="32x32">
<link rel="icon" href="<?php echo esc_url( fathom_site_asset( 'icons/icon-192.png' ) ); ?>" sizes="192x192">
<link rel="apple-touch-icon" href="<?php echo esc_url( fathom_site_asset( 'icons/apple-touch-icon.png' ) ); ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Fathom: Deep Station">
<meta property="og:title" content="<?php echo esc_attr( $title ); ?>">
<meta property="og:description" content="<?php echo esc_attr( $desc ); ?>">
<meta property="og:url" content="<?php echo esc_url( $url ); ?>">
<meta property="og:image" content="<?php echo esc_url( fathom_site_asset( 'img/og.jpg' ) ); ?>">
<meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<link rel="preload" href="<?php echo esc_url( plugins_url( 'assets/fonts/barlow-condensed-latin-700-normal.woff2', __FILE__ ) ); ?>" as="font" type="font/woff2" crossorigin>
<?php if ( 'home' === $page ) : ?>
<link rel="preload" as="image" href="<?php echo esc_url( fathom_site_asset( 'img/hero.webp' ) ); ?>" imagesrcset="<?php echo esc_url( fathom_site_asset( 'img/hero-sm.webp' ) ); ?> 1000w, <?php echo esc_url( fathom_site_asset( 'img/hero.webp' ) ); ?> 2000w" imagesizes="100vw">
<script type="application/ld+json"><?php echo wp_json_encode( array(
	'@context'            => 'https://schema.org',
	'@type'               => 'VideoGame',
	'name'                => 'Fathom: Deep Station',
	'description'         => $desc,
	'url'                 => home_url( '/' ),
	'image'               => fathom_site_asset( 'img/og.jpg' ),
	'genre'               => array( 'Simulation', 'Strategy' ),
	'gamePlatform'        => array( 'iOS', 'Android' ),
	'applicationCategory' => 'Game',
	'publisher'           => array( '@type' => 'Organization', 'name' => 'ModuleFest', 'url' => 'https://modulefest.com' ),
) ); ?></script>
<?php endif; ?>
<link rel="stylesheet" href="<?php echo esc_url( fathom_site_asset( 'site.css' ) ); ?>">
</head>
<body class="p-<?php echo esc_attr( $page ); ?>">
<a class="skip" href="#main">Skip to content</a>
<header class="nav<?php echo 'home' === $page ? '' : ' page'; ?>"><div class="wrap">
	<a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><img src="<?php echo esc_url( fathom_site_asset( 'icons/icon-192.png' ) ); ?>" alt="" width="38" height="38"><span>Fathom<b>:</b><i> Deep Station</i></span></a>
	<ul>
		<li><a href="<?php echo esc_url( home_url( '/#features' ) ); ?>">Features</a></li>
		<li><a href="<?php echo esc_url( home_url( '/#screens' ) ); ?>">Screenshots</a></li>
		<li><a href="<?php echo esc_url( home_url( '/support/' ) ); ?>"<?php echo 'support' === $page ? ' aria-current="page"' : ''; ?>>Support</a></li>
	</ul>
	<a class="pill teal" href="<?php echo esc_url( home_url( '/#get' ) ); ?>">Coming soon</a>
</div></header>
	<?php
}

function fathom_site_foot() {
	?>
<footer><div class="wrap">
	<div class="mf"><strong>ModuleFest</strong><span>&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> ModuleFest. Made in the UK.</span></div>
	<a href="<?php echo esc_url( home_url( '/privacy-policy/' ) ); ?>">Privacy policy</a>
	<a href="<?php echo esc_url( home_url( '/support/' ) ); ?>">Support</a>
	<a href="<?php echo esc_url( home_url( '/delete-account/' ) ); ?>">Delete your data</a>
	<a href="https://modulefest.app/?utm_source=fathom">More ModuleFest games</a>
</div></footer>
<script src="<?php echo esc_url( fathom_site_asset( 'site.js' ) ); ?>" defer></script>
</body>
</html>
	<?php
}

function fathom_site_img( $name, $alt, $w, $h, $lazy = true ) {
	return '<img src="' . esc_url( fathom_site_asset( 'img/' . $name . '.webp' ) ) . '" alt="' . esc_attr( $alt ) . '" width="' . (int) $w . '" height="' . (int) $h . '"' . ( $lazy ? ' loading="lazy" decoding="async"' : '' ) . '>';
}

function fathom_site_render( $page, $notice ) {
	$desc = 'Fathom: Deep Station is a deep-sea research station builder from ModuleFest. Build down into an ocean trench, keep your crew breathing, send subs and divers into the dark and catalogue what lives there.';
	switch ( $page ) {
		case 'privacy':
			fathom_site_head( 'Privacy policy · Fathom: Deep Station', 'How Fathom: Deep Station and this website handle your information.', $page );
			fathom_site_privacy();
			break;
		case 'support':
			fathom_site_head( 'Support · Fathom: Deep Station', 'Help, answers and a way to contact the Fathom: Deep Station team.', $page );
			fathom_site_support( $notice );
			break;
		case 'delete':
			fathom_site_head( 'Delete your data · Fathom: Deep Station', 'How to delete your Fathom: Deep Station data.', $page );
			fathom_site_delete( $notice );
			break;
		case '404':
			fathom_site_head( 'Lost at sea · Fathom: Deep Station', $desc, $page );
			echo '<main id="main"><section class="page-head"><div class="wrap"><span class="kicker">Signal lost</span><h1>Nothing down here</h1><p>That page drifted off into the trench. Head back up to the surface.</p><p><a class="pill teal" href="' . esc_url( home_url( '/' ) ) . '">Back to the station</a></p></div></section></main>';
			break;
		default:
			fathom_site_head( 'Fathom: Deep Station · Build a research station down an ocean trench', $desc, $page );
			fathom_site_home();
	}
	fathom_site_foot();
}

function fathom_site_home() {
	$g = array(
		array( 'station-ui', 'The full station with the surface platform, lifts and crane', 'Your station, top to bottom' ),
		array( 'shark-frenzy', 'A shark frenzy circling the moon pool with doors sealed', 'Shark frenzy' ),
		array( 'crane-storm', 'A storm hits the surface platform while the crane works', 'Storms at the surface' ),
		array( 'dive-result', 'A specimen-collection dive mission result', 'Dive missions' ),
		array( 'sub-upgrades', 'Upgrading the sub in the moon pool', 'Sub upgrades' ),
		array( 'fuel-tanker', 'The fuel tanker Trench Spirit alongside the jetty', 'Tankers and supply ships' ),
		array( 'rooms', 'Ten levels of rooms in cutaway', 'Room by room' ),
		array( 'lighthouse', 'The sub dock with the lighthouse on the headland at dusk', 'The sub dock at dusk' ),
		array( 'splash', 'The Fathom: Deep Station title screen', 'Tap to play' ),
	);
	?>
<main id="main">
<section class="hero" aria-label="Fathom: Deep Station">
	<div class="hero-bg"><img src="<?php echo esc_url( fathom_site_asset( 'img/hero.webp' ) ); ?>" srcset="<?php echo esc_url( fathom_site_asset( 'img/hero-sm.webp' ) ); ?> 1000w, <?php echo esc_url( fathom_site_asset( 'img/hero.webp' ) ); ?> 2000w" sizes="100vw" alt="A cutaway of Deep Station at night: the surface platform with its helipad, lifts and crane above, and lit rooms below the waterline" width="2000" height="1250" fetchpriority="high"></div>
	<div class="caustics"></div><div class="bubbles" aria-hidden="true"></div>
	<div class="wrap">
		<span class="kicker">A ModuleFest game</span>
		<h1>Fathom:<em>Deep Station</em></h1>
		<p class="lede">Build a research station down an ocean trench. Keep your crew breathing, send subs and divers into the dark, and discover what lives at the bottom of the sea.</p>
		<?php echo fathom_site_badges(); // phpcs:ignore ?>
		<p class="soon-note">Coming soon to iPhone, iPad and Android.</p>
	</div>
	<a class="scroll-cue" href="#dive" aria-label="Scroll down"></a>
</section>

<section class="depth" id="dive">
	<div class="wrap">
		<div class="intro reveal">
			<span class="kicker">Down, not up</span>
			<h2>Every level takes you deeper</h2>
			<p>Your station starts at 200 metres with crew quarters, operations and a moon pool. Each new room extends both shafts further into the trench, through four zones of ocean, each darker, colder and stranger than the last.</p>
		</div>
		<div class="bands">
			<div class="band b1 reveal"><b>Twilight</b><strong>200 m</strong><p>The last of the sunlight. Your first rooms, your first sub trips.</p></div>
			<div class="band b2 reveal"><b>Midnight</b><strong>1,000 m</strong><p>No light at all. Bioluminescence and the first predators.</p></div>
			<div class="band b3 reveal"><b>Abyss</b><strong>3,000 m</strong><p>Crushing pressure, thermal vents and creatures nobody has named.</p></div>
			<div class="band b4 reveal"><b>Hadal</b><strong>9,000 m</strong><p>The trench floor. Only the best-built stations get here.</p></div>
		</div>
	</div>
</section>

<section class="features" id="features">
	<div class="wrap">
		<div class="feat tall">
			<div class="shot glow reveal"><?php echo fathom_site_img( 'rooms', 'A cutaway of station levels: battery room, comms centre, airlock, broadcast studio, lab, mess hall, scrubber room, galley, hydroponics and aquarium lounge', 1100, 1189 ); // phpcs:ignore ?></div>
			<div class="reveal">
				<span class="tag">Build</span>
				<h2>A cutaway station with two shafts and 30+ rooms</h2>
				<p>See right inside every room as your crew work, eat, sleep and ride the lifts. A crew lift and a cargo lift run down two shafts, with three rooms on every level.</p>
				<ul>
					<li>Labs, scrubbers, battery rooms, hydroponics, galleys, gyms and a fusion core</li>
					<li>Rooms have rules: the galley beside the mess, airlocks on an outer wall</li>
					<li>Upgrade rooms, switch them off in a brownout, or hold and drag to move them</li>
					<li>Keep oxygen, power, water and morale up, and seal leaks before they spread</li>
				</ul>
			</div>
		</div>

		<div class="feat flip">
			<div class="stack reveal">
				<div class="shot"><?php echo fathom_site_img( 'sub-upgrades', 'The yellow sub docked in the moon pool with its upgrade menu open', 1200, 698 ); // phpcs:ignore ?></div>
				<div class="shot"><?php echo fathom_site_img( 'dive-result', 'A dive mission result card', 1200, 698 ); // phpcs:ignore ?></div>
			</div>
			<div class="reveal">
				<span class="tag">Explore</span>
				<h2>Subs, divers and a dark ocean to map</h2>
				<p>Launch your sub from the moon pool to chart the fog-covered ocean and bring back samples for the lab. Suit up divers in the airlock for hull inspections, salvage runs and shark tagging.</p>
				<ul>
					<li>Upgrade batteries, hull armour, floodlights and scanners</li>
					<li>Catalogue eight strange species, from glass minnows to things much bigger</li>
					<li>Subs turn back on low charge, but a lost sub leaves an SOS wreck to find</li>
				</ul>
			</div>
		</div>

		<div class="feat">
			<div class="shot glow reveal"><?php echo fathom_site_img( 'shark-frenzy', 'Sharks circling the station during a shark frenzy, with the moon pool doors sealed', 1200, 698 ); // phpcs:ignore ?></div>
			<div class="reveal">
				<span class="tag">Survive</span>
				<h2>Something is watching from the dark</h2>
				<p>Trench sharks follow your sub's lights. A hood octopus pries open sample lockers. A giant squid wraps itself around the hull. Jellyfish drift past the portholes, and every event plays out on screen, not just in a log.</p>
				<ul>
					<li>Shark frenzies seal the moon pool and hold your sub inside</li>
					<li>Strange signals, circling creatures and squid attacks to deal with</li>
					<li>Build security, bulkheads and escape pods to keep your crew safe</li>
				</ul>
			</div>
		</div>

		<div class="feat flip">
			<div class="stack reveal">
				<div class="shot"><?php echo fathom_site_img( 'crane-storm', 'A storm with rain lashing the surface platform as the crane unloads cargo', 1200, 698 ); // phpcs:ignore ?></div>
				<div class="shot"><?php echo fathom_site_img( 'fuel-tanker', 'The fuel tanker Trench Spirit alongside the jetty', 1000, 630 ); // phpcs:ignore ?></div>
			</div>
			<div class="reveal">
				<span class="tag">Up top</span>
				<h2>Life on the surface platform</h2>
				<p>Your station hangs beneath a working platform with a helipad, boat jetty, crane and container store. Day turns to night, the wind shifts and the lighthouse sweeps the headland.</p>
				<ul>
					<li>Supply ships, fuel tankers and gas carriers bring credits, power and oxygen</li>
					<li>The helicopter flies in replacement crew and the occasional VIP tour</li>
					<li>Storms ground flights and wash crates off the deck</li>
				</ul>
			</div>
		</div>
	</div>
</section>

<section class="modes">
	<div class="wrap">
		<div class="reveal">
			<span class="kicker">Play your way</span>
			<h2>Missions, modes and plenty to do</h2>
		</div>
		<div class="stats reveal">
			<div class="stat"><strong>1,000</strong><span>missions to complete</span></div>
			<div class="stat"><strong>30+</strong><span>rooms to build</span></div>
			<div class="stat"><strong>28</strong><span>achievements</span></div>
			<div class="stat"><strong>9,000 m</strong><span>to the trench floor</span></div>
		</div>
		<div class="mgrid">
			<div class="mode reveal"><div class="ic" aria-hidden="true">🧭</div><h3>Campaign</h3><p>The full game: ten story missions, then hundreds more, each unlocking new rooms and deeper waters.</p></div>
			<div class="mode reveal"><div class="ic" aria-hidden="true">🌊</div><h3>Zen</h3><p>Relax and build. No hull leaks, no predators and a safety net under your credits.</p></div>
			<div class="mode reveal"><div class="ic" aria-hidden="true">🎓</div><h3>Practice</h3><p>Every room unlocked and plenty of credits, to try out layouts with no pressure.</p></div>
			<div class="mode reveal"><div class="ic" aria-hidden="true">💀</div><h3>Hardcore</h3><p>More leaks, hungrier predators and fewer credits, for double Pearls and a bigger score.</p></div>
		</div>
		<div class="feat flip" style="padding-bottom:0">
			<div class="shot reveal" style="max-width:380px;margin:0 auto"><?php echo fathom_site_img( 'shop', 'The station shop with Pearl packs', 420, 540 ); // phpcs:ignore ?></div>
			<div class="reveal">
				<span class="tag">Pearls</span>
				<h2>Earn Pearls, spend them in the shop</h2>
				<p>Collect Pearls from achievements, missions and quick bonus games like Sonar lock, Hull patch and Specimen match. Swap them for credits and new paint jobs for your sub.</p>
				<p>Fathom is free to download. Optional Pearl packs are bought through the App Store or Google Play.</p>
			</div>
		</div>
	</div>
</section>

<section class="gallery" id="screens">
	<div class="wrap">
		<div class="reveal"><span class="kicker">Take a look</span><h2>Screenshots</h2></div>
		<div class="ggrid">
			<?php foreach ( $g as $s ) : ?>
			<figure style="margin:0" class="reveal"><button type="button" data-full="<?php echo esc_url( fathom_site_asset( 'img/' . $s[0] . '.webp' ) ); ?>" data-alt="<?php echo esc_attr( $s[1] ); ?>"><?php echo fathom_site_img( $s[0], $s[1], 1200, 750 ); // phpcs:ignore ?><figcaption><?php echo esc_html( $s[2] ); ?></figcaption></button></figure>
			<?php endforeach; ?>
		</div>
	</div>
	<dialog class="lb" aria-label="Screenshot"><img alt=""><button class="x" type="button" aria-label="Close">&times;</button><button class="p" type="button" aria-label="Previous">&lsaquo;</button><button class="n" type="button" aria-label="Next">&rsaquo;</button></dialog>
</section>

<section class="cta" id="get">
	<div class="wrap">
		<img class="appicon reveal" src="<?php echo esc_url( fathom_site_asset( 'img/icon.webp' ) ); ?>" alt="The Fathom: Deep Station app icon" width="132" height="132" loading="lazy">
		<h2 class="reveal">Coming soon</h2>
		<p class="reveal">Fathom: Deep Station is on its way to the App Store and Google Play. It is free to download, with optional in-app purchases.</p>
		<?php echo fathom_site_badges(); // phpcs:ignore ?>
	</div>
</section>
</main>
	<?php
}

function fathom_site_privacy() {
	?>
<main id="main">
<section class="page-head"><div class="wrap"><span class="kicker">Privacy</span><h1>Privacy policy</h1><p>How Fathom: Deep Station and this website handle your information. Last updated 16 December 2026 (version 1.1).</p></div></section>
<section class="doc"><div class="wrap">
	<div class="note"><strong>The short version.</strong> Fathom: Deep Station is a game made by ModuleFest. You don't need an account. Your station, progress and settings are saved on your own device. If you sign in to Game Center or Google Play Games, your achievements and scores go to that service, and the app can keep a copy of your save in iCloud or Play Games Saved Games. The game doesn't show adverts, doesn't use analytics or tracking, and never sends your progress to us. Purchases are handled by Apple or Google. We don't sell information about you.</div>

	<h2>Who we are</h2>
	<p>Fathom: Deep Station (the "game") and fathom.modulefest.app (the "website") are made by ModuleFest in the United Kingdom. ModuleFest is responsible for the information described here. You can reach us through our <a href="<?php echo esc_url( home_url( '/support/' ) ); ?>">support page</a>.</p>

	<h2>What stays on your device</h2>
	<p>Your station, missions, credits, Pearls, achievements, your on-device leaderboard, the names you give your station and ships, and your music and sound settings are stored on your phone or tablet. We can't see them. If you delete the app, the copy on your device is removed (see below for the optional copy in iCloud or Play Games Saved Games).</p>

	<h2>What we don't collect</h2>
	<ul>
		<li>No account, name, email address or contact details are needed to play.</li>
		<li>No adverts and no advertising ID.</li>
		<li>No analytics, crash-reporting or tracking tools.</li>
		<li>No location, contacts, photos, camera or microphone access.</li>
	</ul>

	<h2>Sharing your results</h2>
	<p>When you tap Share on a result card, the game opens your device's own share sheet. You choose whether to share and who with. We don't receive anything you share.</p>

	<h2>Purchases</h2>
	<p>Optional in-app purchases (such as Pearl packs) are handled entirely by the App Store or Google Play under their own terms and privacy policies. Purchases are processed by Apple or Google. We receive only standard, anonymous sales reports from them, never your payment details. Your device tells the game that a purchase has completed so it can add what you bought, and your purchase history is kept by Apple or Google in your account with them.</p>

	<h2>Game Center, Google Play Games and cloud save (app versions only)</h2>
	<p>If you are signed in to Game Center (iPhone and iPad) or Google Play Games (Android), the app sends your unlocked achievements and your scores to that service so they appear on its achievements and leaderboards. That service identifies you by its own player ID. On iPhone and iPad the app also keeps a copy of your saved game in your own iCloud storage; on Android it keeps a copy in Google Play Games Saved Games. This lets you continue on a new device.</p>
	<p>These services are run by Apple and Google under your account with them, and their privacy policies apply. ModuleFest does not run a server for the game and cannot see your achievements, scores or cloud saves. Signing in is optional: the game works fully offline without it.</p>
	<p>To remove this data, sign out of Game Center or Google Play Games, or delete it from your Apple ID iCloud settings or your Play Games profile (play.google.com/games/profile). You can also contact us through the <a href="<?php echo esc_url( home_url( '/delete-account/' ) ); ?>">delete-your-data page</a>.</p>

	<h2>Changes to the game</h2>
	<p>If we ever add adverts, analytics or any other feature that handles personal information, we will update this policy before that version is released and describe exactly what is collected and why.</p>

	<h2>This website</h2>
	<p>This website doesn't use tracking or advertising cookies, and it doesn't load fonts, scripts or images from other companies. Like any website, our server may keep standard access logs (such as IP address, browser type and the page requested) for a short time to keep the site secure and working.</p>
	<p>If you send us a message using the support or delete-your-data form, we keep your name, email address, what you wrote and the date, so we can reply. We keep these messages for up to 12 months after the conversation ends, then delete them. We use them only to help you and never for marketing.</p>

	<h2>Children</h2>
	<p>Fathom: Deep Station is suitable for all ages. Because it needs no account and collects no personal information, children can play without giving us their name, email or any other details. Parents can turn off in-app purchases in the device's settings (Screen Time on iPhone and iPad, or purchase authentication in Google Play).</p>

	<h2>Your rights</h2>
	<p>Under UK data protection law you can ask us for a copy of the information we hold about you, ask us to correct it, or ask us to delete it. For the game, we hold nothing about you: achievements, scores and cloud saves are held by Apple or Google, as described above. For website messages, see <a href="<?php echo esc_url( home_url( '/delete-account/' ) ); ?>">Delete your data</a>. If you are unhappy with how we handle your information, you can complain to the Information Commissioner's Office (ico.org.uk).</p>

	<h2>Links to ModuleFest</h2>
	<p>The game and this website may link to ModuleFest's other games and apps. What happens on those sites is covered by their own privacy policies.</p>

	<h2>Contact</h2>
	<p>Questions about this policy? Get in touch through our <a href="<?php echo esc_url( home_url( '/support/' ) ); ?>">support page</a>.</p>
</div></section>
</main>
	<?php
}

function fathom_site_form_bits( $kind ) {
	echo '<input type="hidden" name="_fathom" value="' . esc_attr( wp_create_nonce( 'fathom_' . $kind ) ) . '">';
	echo '<div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>';
}

function fathom_site_notice( $notice ) {
	if ( $notice ) {
		echo '<div class="msg ' . esc_attr( $notice[0] ) . '" role="status">' . esc_html( $notice[1] ) . '</div>';
	}
}

function fathom_site_support( $notice ) {
	?>
<main id="main">
<section class="page-head"><div class="wrap"><span class="kicker">Help</span><h1>Support</h1><p>Stuck at the bottom of the trench? Here are answers to common questions, and a way to reach us.</p></div></section>
<section class="doc"><div class="wrap">
	<h2>Common questions</h2>
	<div class="faq">
		<details><summary>How do I build a room?</summary><p>Tap Build, pick a room, then tap an empty slot. New rooms go on the lowest level or start a new one, which extends both shafts deeper. Some rooms have placement rules (for example, airlocks must be on an outer wall, and the galley must be next to the mess hall). The game tells you why if a slot doesn't work.</p></details>
		<details><summary>Why are my rooms switching off?</summary><p>That's a brownout: your rooms are using more power than you make. Build a Battery room, a Thermal tap on a vent level, or later a Fusion core. You can also tap a room and switch it off until you have more power.</p></details>
		<details><summary>My crew are running out of oxygen</summary><p>Build Scrubber rooms to make oxygen, and keep an eye on hull leaks: seal them quickly before water spreads. A gas carrier at the jetty also tops up your oxygen for a while.</p></details>
		<details><summary>How do I move a room?</summary><p>Press and hold a room, then drag it to an empty slot. You can also use Move room in the menu bar.</p></details>
		<details><summary>Where is my progress saved?</summary><p>On your device. If you're signed in to Game Center or Google Play Games, the app also keeps a copy in iCloud or Play Games Saved Games, so you can carry on on a new device.</p></details>
		<details><summary>I bought Pearls but didn't get them</summary><p>Close and reopen the game with an internet connection, which lets the store finish the purchase. If they still haven't arrived, contact us below with the date of the purchase and your device. Refunds are handled by Apple (reportaproblem.apple.com) or Google Play (your order history).</p></details>
		<details><summary>Can I turn the music or sound off?</summary><p>Yes, use the 🎵 and 🔊 buttons at the top right of the screen.</p></details>
	</div>

	<h2 id="contact">Contact us</h2>
	<p>Found a bug, got an idea, or need help? Send us a message and we'll reply by email.</p>
	<?php fathom_site_notice( $notice ); ?>
	<form class="card" method="post" action="<?php echo esc_url( home_url( '/support/#contact' ) ); ?>">
		<?php fathom_site_form_bits( 'support' ); ?>
		<div class="row">
			<div><label for="f-name">Name <small>(optional)</small></label><input id="f-name" name="name" maxlength="60" autocomplete="name"></div>
			<div><label for="f-email">Email</label><input id="f-email" name="email" type="email" maxlength="120" required autocomplete="email"></div>
		</div>
		<div class="row">
			<div><label for="f-topic">Topic</label><select id="f-topic" name="topic"><option>Help with the game</option><option>Bug report</option><option>Purchases</option><option>Idea or feedback</option><option>Something else</option></select></div>
			<div><label for="f-dev">Device <small>(optional)</small></label><input id="f-dev" name="device" maxlength="80" placeholder="e.g. iPhone 15, Pixel 8"></div>
		</div>
		<label for="f-msg">Message</label><textarea id="f-msg" name="message" rows="6" maxlength="3000" required></textarea>
		<button class="pill teal" type="submit">Send message</button>
	</form>
	<p style="margin-top:18px;font-size:15px;color:var(--dim)">We use your details only to reply. See our <a href="<?php echo esc_url( home_url( '/privacy-policy/' ) ); ?>">privacy policy</a>.</p>
</div></section>
</main>
	<?php
}

function fathom_site_delete( $notice ) {
	?>
<main id="main">
<section class="page-head"><div class="wrap"><span class="kicker">Your data</span><h1>Delete your data</h1><p>Fathom: Deep Station keeps your game on your own device (and, if you choose, in iCloud or Play Games), never on our servers.</p></div></section>
<section class="doc"><div class="wrap">
	<h2>The quickest way: on your device</h2>
	<p>To delete everything the game has saved on your device, uninstall the app. Your station, progress, Pearls and settings are removed with it. There is no account to close.</p>
	<p>If you signed in to Game Center or Google Play Games, your achievements, scores and cloud save are held by Apple or Google. Sign out of that service, or delete the data in your Apple ID iCloud settings (Settings, your name, iCloud, Manage Storage) or your Play Games profile (play.google.com/games/profile).</p>
	<p>Purchases are recorded by the App Store or Google Play in your account with them, under their own policies.</p>
	<h2>Anything else</h2>
	<p>If you've been in touch with us (for example through the support form) and want us to delete what we hold, ask here and we'll do it within 30 days.</p>
	<?php fathom_site_notice( $notice ); ?>
	<form class="card" method="post" action="<?php echo esc_url( home_url( '/delete-account/' ) ); ?>">
		<?php fathom_site_form_bits( 'delete' ); ?>
		<div class="row">
			<div><label for="d-name">Name <small>(optional)</small></label><input id="d-name" name="name" maxlength="60" autocomplete="name"></div>
			<div><label for="d-email">Email <small>(so we can find you and confirm)</small></label><input id="d-email" name="email" type="email" maxlength="120" required autocomplete="email"></div>
		</div>
		<label for="d-what">Anything that helps us find your data <small>(optional)</small></label><textarea id="d-what" name="message" rows="3" maxlength="500"></textarea>
		<button class="pill teal" type="submit">Ask us to delete my data</button>
	</form>
</div></section>
</main>
	<?php
}
