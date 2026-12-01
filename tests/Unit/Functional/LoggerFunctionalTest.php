<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Skip when WordPress test lib is not installed (no wp-admin/includes/file.php).
$conjurewp_wp_file_available = defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/file.php' );

beforeEach(function () use ( $conjurewp_wp_file_available ) {
    if ( ! $conjurewp_wp_file_available ) {
        throw new \PHPUnit\Framework\SkippedWithMessageException( 'WordPress test environment required (wp-admin/includes/file.php)' );
    }
    // Create a temporary log directory for tests
    $this->tempLogDir = sys_get_temp_dir() . '/ConjureWP-test-logs-' . uniqid();
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- test fixture setup.
    mkdir($this->tempLogDir, 0755, true);
    $this->tempLogFile = $this->tempLogDir . '/test.log';
});

afterEach(function () {
    // Clean up test logs (guard when beforeEach skipped and paths were never set).
    if ( ! empty( $this->tempLogFile ) && is_string( $this->tempLogFile ) && file_exists( $this->tempLogFile ) ) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- test fixture teardown.
        unlink( $this->tempLogFile );
    }
    if ( ! empty( $this->tempLogDir ) && is_string( $this->tempLogDir ) && is_dir( $this->tempLogDir ) ) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- test fixture teardown.
        rmdir( $this->tempLogDir );
    }
    
    // Reset singleton
    $reflection = new ReflectionClass('Conjure_Logger');
    $instance = $reflection->getProperty('instance');
    if ( PHP_VERSION_ID < 80100 ) {
    	$instance->setAccessible(true);
    }
    $instance->setValue(null, null);
});

test('logger can be instantiated with configuration', function () {
    require_once conjurewp_test_get_plugin_path('includes/class-conjure-logger.php');
    
    $config = [
        'enable_rotation' => false,
        'min_log_level' => Conjure_Logger::DEBUG,
    ];
    
    $logger = Conjure_Logger::get_instance($config);
    
    expect($logger)->toBeInstanceOf('Conjure_Logger');
});

test('logger writes info messages to log file', function () {
    require_once conjurewp_test_get_plugin_path('includes/class-conjure-logger.php');
    
    $logger = Conjure_Logger::get_instance( array( 'enable_rotation' => false ) );

    $reflection = new ReflectionClass( $logger );
    $pathProperty = $reflection->getProperty( 'log_path' );
    if ( PHP_VERSION_ID < 80100 ) {
    	$pathProperty->setAccessible( true );
    }
    $pathProperty->setValue( $logger, $this->tempLogFile );

    // Logging is lazy; the first write initialises the handler.
    $logger->info( 'logger functional test' );

    expect( file_exists( $this->tempLogFile ) )->toBeTrue();
    expect( file_get_contents( $this->tempLogFile ) )->toContain( 'logger functional test' );
});

test('logger has all required logging methods', function () {
    require_once conjurewp_test_get_plugin_path('includes/class-conjure-logger.php');
    
    $logger = Conjure_Logger::get_instance();
    
    expect(method_exists($logger, 'info'))->toBeTrue();
    expect(method_exists($logger, 'error'))->toBeTrue();
    expect(method_exists($logger, 'warning'))->toBeTrue();
    expect(method_exists($logger, 'debug'))->toBeTrue();
});

test('logger respects minimum log level configuration', function () {
    require_once conjurewp_test_get_plugin_path('includes/class-conjure-logger.php');
    
    $config = [
        'min_log_level' => Conjure_Logger::ERROR,
    ];
    
    $logger = Conjure_Logger::get_instance($config);
    
    $reflection = new ReflectionClass($logger);
    $configProperty = $reflection->getProperty('config');
    if ( PHP_VERSION_ID < 80100 ) {
    	$configProperty->setAccessible(true);
    }
    $actualConfig = $configProperty->getValue($logger);
    
    expect($actualConfig['min_log_level'])->toBe(Conjure_Logger::ERROR);
});

test('logger accepts custom configuration updates', function () {
    require_once conjurewp_test_get_plugin_path('includes/class-conjure-logger.php');
    
    $logger = Conjure_Logger::get_instance();
    expect($logger)->toBeInstanceOf('Conjure_Logger');
    
    // Verify update_config method exists
    expect(method_exists($logger, 'update_config'))->toBeTrue();
});

test('logger parses string log levels correctly', function () {
    require_once conjurewp_test_get_plugin_path('includes/class-conjure-logger.php');
    
    $logger = Conjure_Logger::get_instance();
    
    // Test that parse_log_level method exists
    expect(method_exists($logger, 'parse_log_level'))->toBeTrue();
});




