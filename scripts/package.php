<?php
// Build the install ZIP from a restricted set of runtime paths. No working-copy snapshots.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
if ( ! class_exists( 'ZipArchive' ) ) {
	throw new RuntimeException( 'Enable the PHP zip extension to build the plugin.' );
}

$root = dirname( __DIR__ );
$main = 'refresh-storyengine.php';
if ( ! preg_match( '/Version: (\d+\.\d+\.\d+)/', file_get_contents( $root . '/' . $main ), $match ) ) {
	throw new RuntimeException( 'Invalid plugin version.' );
}
$files = array( $main, 'THIRD-PARTY.md', 'assets/icons/LICENSE.txt', 'assets/fonts/cardo/LICENSE.txt' );
foreach ( array( 'LICENSE', 'LICENSE.txt' ) as $license ) {
	if ( file_exists( $root . '/' . $license ) ) {
		$files[] = $license;
	}
}
foreach ( array( 'includes', 'assets' ) as $folder ) {
	$tree = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $folder, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $tree as $file ) {
		$name = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
		if ( in_array( $name, $files, true ) ) {
			continue;
		}
		if ( $file->isLink() || ! preg_match( '~^(includes/(?:[A-Za-z]+/)*[A-Za-z0-9]+\.php|assets/(?:css/[\w-]+\.css|js/[\w-]+\.js|fonts/cardo/[\w-]+\.woff2))$~D', $name ) ) {
			throw new RuntimeException( 'Unexpected runtime file: ' . $name );
		}
		$files[] = $name;
	}
}
sort( $files );
$dir = $root . '/dist';
if ( is_link( $dir ) || ( ! is_dir( $dir ) && ! mkdir( $dir ) ) ) {
	throw new RuntimeException( 'Expected a local dist directory.' );
}
$target = $dir . '/refresh-storyengine-' . $match[1] . '.zip';
$zip = new ZipArchive();
if ( is_link( $target ) || true !== $zip->open( $target, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
	throw new RuntimeException( 'Could not write the plugin ZIP.' );
}
foreach ( $files as $name ) {
	$file = $root . '/' . $name;
	$entry = 'refresh-storyengine/' . $name;
	if ( is_link( $file ) || ! is_file( $file ) || 0 !== strpos( realpath( $file ), $root . DIRECTORY_SEPARATOR ) || ! $zip->addFile( $file, $entry ) ) {
		throw new RuntimeException( 'Cannot package: ' . $name );
	}
	if ( method_exists( $zip, 'setMtimeName' ) ) {
		$zip->setMtimeName( $entry, 946684800 );
	}
}
if ( ! $zip->close() || true !== $zip->open( $target, ZipArchive::CHECKCONS ) || $zip->numFiles !== count( $files ) ) {
	throw new RuntimeException( 'Invalid plugin archive.' );
}
foreach ( $files as $name ) {
	if ( file_get_contents( $root . '/' . $name ) !== $zip->getFromName( 'refresh-storyengine/' . $name ) ) {
		throw new RuntimeException( 'Archive mismatch: ' . $name );
	}
}
$zip->close();
echo basename( $target ) . ' | ' . count( $files ) . ' verified files | SHA256 ' . hash_file( 'sha256', $target ) . PHP_EOL;
