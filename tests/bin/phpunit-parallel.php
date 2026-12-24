<?php
/**
 * Runs the PHPUnit suite in several processes at once. Run `make test`, or `php tests/bin/phpunit-parallel.php`
 * where `vendor/bin/phpunit` works.
 *
 * Every process runs different test files and has its own database tables, through WORDPRESS_TABLE_PREFIX.
 * wp-env's test configuration reads that, and tests/bin/install-wp-tests.sh sets it up too. Without it the
 * processes would delete each other's tables, so this stops if the configuration doesn't use it.
 *
 * Set WPJM_TEST_PROCESSES to change the number of processes.
 *
 * @package wp-job-manager
 */

// phpcs:disable

if ( $argc > 1 ) {
	fwrite( STDERR, "This always runs the whole suite. Run vendor/bin/phpunit to use its options.\n" );
	exit( 1 );
}

$root      = dirname( __DIR__, 2 );
$processes = max( 1, (int) ( getenv( 'WPJM_TEST_PROCESSES' ) ?: 4 ) );
$tests_dir = getenv( 'WP_TESTS_DIR' ) ?: '/tmp/wordpress-tests-lib';

if ( false === strpos( (string) @file_get_contents( $tests_dir . '/wp-tests-config.php' ), 'WORDPRESS_TABLE_PREFIX' ) ) {
	fwrite( STDERR, "$tests_dir/wp-tests-config.php doesn't use WORDPRESS_TABLE_PREFIX. Run vendor/bin/phpunit instead, or set up the tests again.\n" );
	exit( 1 );
}

require $root . '/vendor/autoload.php';

// Find the test files with PHPUnit's own code, so that none are left out.
$files  = [];
$config = ( new PHPUnit\TextUI\XmlConfiguration\Loader() )->load( $root . '/phpunit.xml.dist' );
foreach ( $config->testSuite() as $suite ) {
	$paths   = [];
	$exclude = [];
	foreach ( $suite->exclude() as $file ) {
		$exclude[] = $file->path();
	}
	foreach ( $suite->directories() as $directory ) {
		$paths = array_merge( $paths, ( new SebastianBergmann\FileIterator\Facade() )->getFilesAsArray( $directory->path(), $directory->suffix(), $directory->prefix(), $exclude ) );
	}
	foreach ( $suite->files() as $file ) {
		$paths[] = $file->path();
	}
	foreach ( $paths as $path ) {
		$files[ $path ] = filesize( $path );
	}
}

if ( ! $files ) {
	fwrite( STDERR, "No test files found.\n" );
	exit( 1 );
}

// Give each file, largest first, to the process with the least to do. The size is a rough guide to the time.
arsort( $files );
$groups = array_fill( 0, min( $processes, count( $files ) ), [] );
$sizes  = array_fill( 0, count( $groups ), 0 );
foreach ( $files as $path => $size ) {
	$group              = array_search( min( $sizes ), $sizes, true );
	$groups[ $group ][] = $path;
	$sizes[ $group ]   += $size;
}

$temp = sys_get_temp_dir() . '/wpjm-phpunit-' . getmypid();
mkdir( $temp );

$running = [];
foreach ( $groups as $i => $paths ) {
	// The same configuration, with only this process's files.
	$document = new DOMDocument();
	$document->load( $root . '/phpunit.xml.dist' );
	$document->documentElement->setAttribute( 'bootstrap', $root . '/' . $document->documentElement->getAttribute( 'bootstrap' ) );
	foreach ( [ 'testsuites', 'filter' ] as $tag ) {
		foreach ( iterator_to_array( $document->getElementsByTagName( $tag ) ) as $element ) {
			$element->parentNode->removeChild( $element );
		}
	}
	$suite = $document->createElement( 'testsuite' );
	$suite->setAttribute( 'name', 'WPJM Test Suite ' . ( $i + 1 ) );
	sort( $paths );
	foreach ( $paths as $path ) {
		$suite->appendChild( $document->createElement( 'file', $path ) );
	}
	$document->documentElement->appendChild( $document->createElement( 'testsuites' ) )->appendChild( $suite );
	$document->save( "$temp/$i.xml" );

	$running[ $i ] = proc_open(
		[ PHP_BINARY, $root . '/vendor/bin/phpunit', '-c', "$temp/$i.xml", '--log-junit', "$temp/$i.junit.xml" ],
		[ [ 'file', '/dev/null', 'r' ], [ 'file', "$temp/$i.log", 'w' ], [ 'redirect', 1 ] ],
		$pipes,
		$root,
		[ 'WORDPRESS_TABLE_PREFIX' => "wpjmtest{$i}_" ] + getenv()
	);
}

$start  = microtime( true );
$failed = 0;
$totals = [ 'tests' => 0, 'assertions' => 0, 'errors' => 0, 'failures' => 0, 'skipped' => 0 ];
while ( $running ) {
	foreach ( $running as $i => $process ) {
		$status = proc_get_status( $process );
		if ( $status['running'] ) {
			continue;
		}
		unset( $running[ $i ] );
		$code = $status['exitcode'];

		// Without results the process stopped before the end, whatever its exit code.
		$results = @simplexml_load_file( "$temp/$i.junit.xml" );
		if ( 0 !== $code || ! $results || $results->testsuite['errors'] > 0 || $results->testsuite['failures'] > 0 ) {
			$failed++;
		}
		if ( $results ) {
			foreach ( $totals as $name => $total ) {
				$totals[ $name ] += (int) $results->testsuite[ $name ];
			}
		}
		printf( "\n=== Process %d of %d, exit code %d%s ===\n", $i + 1, count( $groups ), $code, $results ? '' : ', stopped early' );
		echo file_get_contents( "$temp/$i.log" );
	}
	usleep( 50000 );
}

array_map( 'unlink', array_merge( glob( "$temp/*" ), glob( "$temp/.phpunit*" ) ) );
rmdir( $temp );

printf(
	"\n%s\nTests: %d, Assertions: %d, Errors: %d, Failures: %d, Skipped: %d. Time: %ds in %d processes.\n",
	$failed ? 'FAILURES! See the output of each process above.' : 'OK',
	$totals['tests'],
	$totals['assertions'],
	$totals['errors'],
	$totals['failures'],
	$totals['skipped'],
	round( microtime( true ) - $start ),
	count( $groups )
);
exit( $failed ? 1 : 0 );
