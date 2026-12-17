<?php
// Test data. Run with: wp eval-file wp-content/plugins/wordpress-media-cleanup-redirect/dev/seed.php
$parent = wp_insert_post( array( 'post_title' => 'Parent', 'post_status' => 'publish' ) );

$media = array(
	array( 'Catalogo Wedding 2023', $parent ),
	array( 'CATALOGO WEDDING 2024', $parent ),
	array( 'Catalogo wedding notes', 0 ),
	array( 'Other catalog', $parent ),
);

foreach ( $media as $i => $row ) {
	$file = wp_upload_dir()['path'] . "/seed-$i.pdf";
	file_put_contents( $file, "%PDF-1.4\n%%EOF" );
	$id = wp_insert_attachment(
		array(
			'post_title'     => $row[0],
			'post_mime_type' => 'application/pdf',
			'post_status'    => 'inherit',
		),
		$file,
		$row[1]
	);
	echo "Created media #$id: {$row[0]}\n";
}
