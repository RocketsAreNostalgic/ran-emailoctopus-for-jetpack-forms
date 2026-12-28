<?php
/**
 * WordPress integration-test bootstrap.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

$ran_emailoctopus_for_jetpack_forms_tests_dir = getenv( 'WP_TESTS_DIR' );
$ran_emailoctopus_for_jetpack_forms_autoload  = dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! $ran_emailoctopus_for_jetpack_forms_tests_dir ) {
	$ran_emailoctopus_for_jetpack_forms_tests_dir = '/tmp/wordpress-tests-lib';
}

if ( ! file_exists( $ran_emailoctopus_for_jetpack_forms_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test library is not installed. Set WP_TESTS_DIR before running PHPUnit.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Test bootstrap runs before WordPress is loaded.
	exit( 1 );
}

if ( file_exists( $ran_emailoctopus_for_jetpack_forms_autoload ) ) {
	require_once $ran_emailoctopus_for_jetpack_forms_autoload;
}

if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The WordPress test library reads this exact name.
}

require_once $ran_emailoctopus_for_jetpack_forms_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/ran-emailoctopus-for-jetpack-forms.php';
	}
);

// Jetpack is there, in the oldest version that works.
define( 'JETPACK__VERSION', '15.7.1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Jetpack's own name.

// Jetpack registers these only when its forms are turned on. Versions before 15.7.1 leave out the saved forms.
tests_add_filter(
	'init',
	static function () {
		register_post_type( 'feedback', array( 'public' => false ) );
		register_post_type( 'jetpack_form', array( 'public' => false ) );
	}
);

require $ran_emailoctopus_for_jetpack_forms_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/class-emailoctopus-api-double.php';
require_once __DIR__ . '/trait-rendered-form.php';
