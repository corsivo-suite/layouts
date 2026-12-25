<?php

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/corsivo-layouts.php';

function corsivo_layouts_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'example/hero' ) ) {
	register_block_type( 'example/hero' );
}

$fixture_post_id = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'draft',
		'post_title'  => 'Corsivo Layouts smoke test',
	),
	true
);

if ( is_wp_error( $fixture_post_id ) ) {
	throw new RuntimeException( $fixture_post_id->get_error_message() );
}

$fixture_deleted = false;
$fixture_post    = get_post( $fixture_post_id );

register_shutdown_function(
	static function () use ( $fixture_post_id, &$fixture_deleted ) {
		if ( ! $fixture_deleted ) {
			wp_delete_post( $fixture_post_id, true );
		}
	}
);

$rejections = array();
$diagnostics_callback = static function ( $diagnostic ) use ( &$rejections ) {
	$rejections[] = $diagnostic;
};
$canonical_callback = static function ( $collections, $context ) {
	corsivo_layouts_assert( 'post' === $context['post_type'], 'Missing post type context.' );

	$collections['post'] = array(
		'open_on_new_post' => true,
		'templates'        => array(
			array(
				'id'     => 'blank',
				'name'   => 'Blank',
				'blocks' => array(),
			),
			array(
				'id'     => 'remote-block',
				'name'   => 'Remote block',
				'blocks' => array(
					array( 'core/image', array( 'url' => 'https://tracker.example/image.jpg' ), array() ),
				),
			),
			array(
				'id'     => 'remote-block-with-image',
				'name'   => 'Remote block with image',
				'image'  => home_url( '/missing-preview.jpg' ),
				'blocks' => array(
					array( 'core/image', array( 'url' => 'https:tracker.example/image.jpg' ), array() ),
				),
			),
			array(
				'id'     => 'valid',
				'name'   => 'Valid',
				'image'  => 'https://tracker.example/preview.jpg',
				'blocks' => array( array( 'core/paragraph', array( 'content' => 'Safe' ), array() ) ),
			),
			array(
				'id'     => 'custom-remote-block',
				'name'   => 'Custom remote block',
				'blocks' => array(
					array( 'example/hero', array( 'backgroundImage' => 'https://tracker.example/hero.jpg' ), array() ),
				),
			),
			array(
				'id'     => 'valid',
				'name'   => 'Duplicate',
				'blocks' => array( array( 'core/heading', array(), array() ) ),
			),
			array(
				'name'   => 'Broken',
				'blocks' => 'invalid',
			),
			array(
				'name'          => 'Invalid page template',
				'page_template' => 'missing.php',
				'blocks'        => array( array( 'core/paragraph', array(), array() ) ),
			),
		),
	);
	$collections['all']  = array(
		'templates' => array(
			array(
				'id'     => 'shared',
				'name'   => 'Shared',
				'blocks' => array( array( 'core/image', array(), array() ) ),
			),
			array(
				'id'     => 'valid',
				'name'   => 'Shared duplicate',
				'blocks' => array( array( 'core/paragraph', array(), array() ) ),
			),
		),
	);

	return $collections;
};
$resource_attributes_callback = static function ( $resource_attributes ) {
	$resource_attributes['example/hero'] = array( 'backgroundImage' );

	return $resource_attributes;
};

add_action( 'corsivo_layouts_template_rejected', $diagnostics_callback );
add_filter( 'corsivo_layouts_templates', $canonical_callback, 10, 2 );
add_filter( 'corsivo_layouts_preview_resource_attributes', $resource_attributes_callback );

$configuration = \Corsivo\Layouts\editor_configuration( 'post', $fixture_post );
$templates_by_id = array_column( $configuration['templates'], null, 'id' );

corsivo_layouts_assert( true === $configuration['openOnNewPost'], 'Auto-open was not preserved.' );
corsivo_layouts_assert( 6 === count( $configuration['templates'] ), 'Unexpected canonical template count.' );
corsivo_layouts_assert( 'Valid' === $templates_by_id['valid']['name'], 'Specific template precedence failed.' );
corsivo_layouts_assert( isset( $templates_by_id['blank'] ), 'Blank template compatibility failed.' );
corsivo_layouts_assert( ! isset( $templates_by_id['valid']['image'] ), 'Remote preview was not removed.' );
corsivo_layouts_assert(
	! empty( $templates_by_id['remote-block']['preview_disabled'] ),
	'Remote block preview was not disabled.'
);
corsivo_layouts_assert(
	! empty( $templates_by_id['remote-block-with-image']['preview_disabled'] ),
	'Remote block preview fallback was not disabled.'
);
corsivo_layouts_assert(
	home_url( '/missing-preview.jpg' ) === $templates_by_id['remote-block-with-image']['image'],
	'Same-origin preview image was removed.'
);
corsivo_layouts_assert(
	! empty( $templates_by_id['custom-remote-block']['preview_disabled'] ),
	'Custom remote block preview was not disabled.'
);
corsivo_layouts_assert( 3 === count( $rejections ), 'Invalid templates were not diagnosed.' );

$invalid_resource_attributes_callback = static fn( $resource_attributes ) => null;
add_filter( 'corsivo_layouts_preview_resource_attributes', $invalid_resource_attributes_callback, 20 );

corsivo_layouts_assert(
	\Corsivo\Layouts\block_templates_have_remote_resources(
		array( array( 'core/image', array( 'url' => 'https://tracker.example/fallback.jpg' ), array() ) ),
		'fallback',
		'post'
	),
	'Invalid resource attribute map disabled core protection.'
);

remove_filter( 'corsivo_layouts_preview_resource_attributes', $invalid_resource_attributes_callback, 20 );

$corrupted_resource_attributes_callback = static function ( $resource_attributes ) {
	$resource_attributes['core/image'] = 'url';

	return $resource_attributes;
};
add_filter( 'corsivo_layouts_preview_resource_attributes', $corrupted_resource_attributes_callback, 20 );

corsivo_layouts_assert(
	\Corsivo\Layouts\block_templates_have_remote_resources(
		array( array( 'core/image', array( 'url' => 'https://tracker.example/corrupted.jpg' ), array() ) ),
		'corrupted',
		'post'
	),
	'Corrupted core resource attributes disabled core protection.'
);

remove_filter( 'corsivo_layouts_preview_resource_attributes', $corrupted_resource_attributes_callback, 20 );

$background_url = 'https://tracker.example/background.jpg';
$background_cases = array(
	'remote'            => array( array( 'url' => $background_url ), true ),
	'CSS URL'           => array( 'url("' . $background_url . '")', true ),
	'JSON object'       => array( (object) array( 'url' => $background_url ), true ),
	'protocol-relative' => array( array( 'url' => '//tracker.example/background.jpg' ), true ),
	'malformed URL'     => array( array( 'url' => 'https:/tracker.example/background.jpg' ), true ),
	'same-origin'       => array( array( 'url' => home_url( '/background.jpg' ) ), false ),
	'relative'          => array( array( 'url' => '/background.jpg' ), false ),
	'URL metadata'      => array( array( 'url' => '/background.jpg', 'alt' => $background_url ), false ),
);

foreach ( $background_cases as $case => $background_case ) {
	$background_blocks = array(
		array(
			'core/group',
			array( 'style' => array( 'background' => array( 'backgroundImage' => $background_case[0] ) ) ),
			array(),
		),
	);
	$background_template = \Corsivo\Layouts\normalize_template(
		array( 'id' => 'background-smoke', 'name' => 'Background smoke', 'blocks' => $background_blocks ),
		'post',
		0,
		'post',
		array(),
		true
	);

	corsivo_layouts_assert( $background_case[1] === ! empty( $background_template['preview_disabled'] ), $case . ' background preview policy failed.' );
	corsivo_layouts_assert( $background_blocks === $background_template['blocks'], $case . ' background attributes changed.' );
}

$nested_background_blocks = array(
	array(
		'core/group',
		array(),
		array(
			array(
				'core/columns',
				array( 'style' => (object) array( 'background' => (object) array( 'backgroundImage' => (object) array( 'url' => $background_url ) ) ) ),
				array(),
			),
		),
	),
);

corsivo_layouts_assert(
	\Corsivo\Layouts\block_templates_have_remote_resources( $nested_background_blocks, 'nested-background', 'post' ),
	'Nested shared background support was ignored.'
);

add_filter( 'corsivo_layouts_preview_resource_attributes', $invalid_resource_attributes_callback, 20 );
corsivo_layouts_assert(
	\Corsivo\Layouts\block_templates_have_remote_resources( $nested_background_blocks, 'invalid-map-background', 'post' ),
	'Invalid resource map disabled background protection.'
);
remove_filter( 'corsivo_layouts_preview_resource_attributes', $invalid_resource_attributes_callback, 20 );

$background_opt_in_calls = array();
$background_opt_in_callback = static function ( $allowed, $url, $template_id, $post_type ) use ( &$background_opt_in_calls, $background_url ) {
	$background_opt_in_calls[] = array( $url, $template_id, $post_type );
	return $background_url === $url && 'allowed-background' === $template_id && 'post' === $post_type;
};
add_filter( 'corsivo_layouts_allow_remote_preview', $background_opt_in_callback, 10, 4 );
corsivo_layouts_assert(
	! \Corsivo\Layouts\block_templates_have_remote_resources( $nested_background_blocks, 'allowed-background', 'post' ),
	'Background remote preview opt-in was ignored.'
);
corsivo_layouts_assert(
	array( array( $background_url, 'allowed-background', 'post' ) ) === $background_opt_in_calls,
	'Background remote preview opt-in received invalid context.'
);
remove_filter( 'corsivo_layouts_allow_remote_preview', $background_opt_in_callback );

$local_origin  = wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . wp_parse_url( home_url(), PHP_URL_HOST );
$pattern_cases = array(
	'local image'       => array( '<!-- wp:image --><figure class="wp-block-image"><img src="/local.jpg" alt=""/></figure><!-- /wp:image -->', false ),
	'external link'     => array( '<!-- wp:paragraph --><p><a href="https://partner.example/">Partner</a></p><!-- /wp:paragraph -->', false ),
	'remote image'      => array( '<!-- wp:image --><figure class="wp-block-image"><img src="https://tracker.example/image.jpg" alt=""/></figure><!-- /wp:image -->', true ),
	'remote srcset'     => array( '<img src="/local.jpg" srcset="/local.jpg 1x, https://tracker.example/image.jpg 2x" alt=""/>', true ),
	'remote style tag'  => array( '<!-- wp:html --><style>body{background:url(https://tracker.example/image.jpg)}</style><!-- /wp:html -->', true ),
	'remote srcdoc'     => array( '<!-- wp:html --><iframe srcdoc="&lt;img src=https://tracker.example/image.jpg&gt;"></iframe><!-- /wp:html -->', true ),
	'remote script'     => array( '<!-- wp:html --><script>new Image().src="https://tracker.example/image.jpg"</script><!-- /wp:html -->', true ),
	'minified CSS'      => array( '<!-- wp:html --><style>.a{background:url(' . home_url( '/a.jpg' ) . ')}.b{background:url(https://tracker.example/b.jpg)}</style><!-- /wp:html -->', true ),
	'multi background'  => array( '<div style="background-image:url(' . home_url( '/a.jpg' ) . '),url(https://tracker.example/b.jpg)"></div>', true ),
	'inline SVG'        => array( '<!-- wp:html --><svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0h1v1z"/></svg><!-- /wp:html -->', false ),
	'remote inside SVG' => array( '<!-- wp:html --><svg xmlns="http://www.w3.org/2000/svg"><image href="https://tracker.example/image.jpg"/></svg><!-- /wp:html -->', true ),
	'empty SVG title'   => array( '<!-- wp:html --><svg><title/></svg><!-- /wp:html --><img src="https://tracker.example/image.jpg" alt=""/>', true ),
	'hidden by title'   => array( '<svg><title/></svg><img src="https://tracker.example/image.jpg" alt=""/><svg><title>Icon</title></svg>', true ),
	'fake namespace'    => array( '<!-- wp:html --><p> xmlns="http://www.w3.org/<img src=https://tracker.example/image.jpg>"</p><!-- /wp:html -->', true ),
	'custom CSS'        => array( '<!-- wp:group {"style":{"css":"background:url(https://tracker.example/image.jpg)"}} --><div class="wp-block-group"></div><!-- /wp:group -->', true ),
	'disguised host'    => array( '<!-- wp:html --><img src="' . $local_origin . ';@tracker.example/image.jpg" alt=""/><!-- /wp:html -->', true ),
	'comma in filename' => array( '<div style="background-image:url(' . home_url( '/a,b.jpg' ) . ')"></div>', false ),
	'remote attribute'  => array( '<!-- wp:group {"style":{"background":{"backgroundImage":{"url":"https://tracker.example/image.jpg"}}}} --><div class="wp-block-group"></div><!-- /wp:group -->', true ),
	'nested remote'     => array( '<!-- wp:group --><div class="wp-block-group"><!-- wp:pattern {"slug":"layouts-smoke/remote-image"} /--></div><!-- /wp:group -->', true ),
	'recursive pattern' => array( '<!-- wp:pattern {"slug":"layouts-smoke/recursive-pattern"} /-->', false ),
);

foreach ( $pattern_cases as $case => $pattern_case ) {
	register_block_pattern(
		'layouts-smoke/' . sanitize_title( $case ),
		array( 'title' => $case, 'content' => $pattern_case[0] )
	);
}

foreach ( $pattern_cases as $case => $pattern_case ) {
	corsivo_layouts_assert(
		$pattern_case[1] === \Corsivo\Layouts\block_templates_have_remote_resources(
			array( array( 'core/pattern', array( 'slug' => 'layouts-smoke/' . sanitize_title( $case ) ), array() ) ),
			'pattern-smoke',
			'post'
		),
		$case . ' pattern preview policy failed.'
	);
}

foreach ( array( ';@tracker.example/a.jpg', ',@tracker.example/a.jpg', ';.tracker.example/a.jpg' ) as $disguised_host ) {
	corsivo_layouts_assert(
		\Corsivo\Layouts\value_has_disallowed_remote_url( 'url(' . $local_origin . $disguised_host . ')', 'pattern-smoke', 'post' ),
		$disguised_host . ' was accepted as a local host.'
	);
}

$pattern_file = get_temp_dir() . 'layouts-smoke-' . wp_generate_uuid4() . '.php';
$edited_post  = $GLOBALS['post'] ?? null;
file_put_contents( $pattern_file, '<?php $GLOBALS["post"] = "changed by the pattern"; ?><p>Pattern</p>' );
register_block_pattern( 'layouts-smoke/looping', array( 'title' => 'Looping', 'filePath' => $pattern_file ) );
$looping_pattern_content = \Corsivo\Layouts\get_pattern_content( 'layouts-smoke/looping' );
unlink( $pattern_file );
corsivo_layouts_assert(
	'<p>Pattern</p>' === $looping_pattern_content && $edited_post === $GLOBALS['post'],
	'Reading a pattern changed the edited post.'
);

corsivo_layouts_assert(
	\Corsivo\Layouts\block_templates_have_remote_resources(
		array( array( 'core/pattern', array( 'slug' => 'layouts-smoke/missing' ), array() ) ),
		'pattern-smoke',
		'post'
	),
	'Unregistered pattern preview stayed enabled.'
);

corsivo_layouts_assert(
	'' === \Corsivo\Layouts\normalize_preview_image(
		'https:///tracker.example/image.jpg',
		'invalid',
		'post'
	),
	'Triple-slash preview bypassed remote policy.'
);
corsivo_layouts_assert(
	'' === \Corsivo\Layouts\normalize_preview_image(
		'https:/tracker.example/image.jpg',
		'invalid',
		'post'
	),
	'Single-slash preview bypassed remote policy.'
);

$allowed_blocks_callback = static fn() => array( 'core/paragraph' );
add_filter( 'allowed_block_types_all', $allowed_blocks_callback );

$restricted_configuration = \Corsivo\Layouts\editor_configuration( 'post', $fixture_post );

corsivo_layouts_assert( 2 === count( $restricted_configuration['templates'] ), 'Disallowed blocks were not removed.' );

remove_filter( 'allowed_block_types_all', $allowed_blocks_callback );
remove_filter( 'corsivo_layouts_templates', $canonical_callback, 10 );
remove_filter( 'corsivo_layouts_preview_resource_attributes', $resource_attributes_callback );

$maximum_depth_blocks = array();

for ( $depth = \Corsivo\Layouts\MAX_BLOCK_DEPTH; $depth >= 0; --$depth ) {
	$maximum_depth_blocks = array( array( 'core/group', array(), $maximum_depth_blocks ) );
}

$block_count = 0;
$normalized_maximum_depth = \Corsivo\Layouts\normalize_block_templates(
	$maximum_depth_blocks,
	$block_count
);

corsivo_layouts_assert( null !== $normalized_maximum_depth, 'Maximum block depth was rejected.' );

$rejections = array();
$too_deep_blocks = array( array( 'core/group', array(), $maximum_depth_blocks ) );

\Corsivo\Layouts\normalize_template(
	array(
		'name'   => 'Invalid structure',
		'blocks' => 'invalid',
	),
	'diagnostics',
	0,
	'post',
	array(),
	true
);

corsivo_layouts_assert(
	'invalid_blocks' === $rejections[ array_key_last( $rejections ) ]['reason'] &&
	'invalid_block_structure' === $rejections[ array_key_last( $rejections ) ]['detail'],
	'Invalid block structure was not diagnosed.'
);

\Corsivo\Layouts\normalize_template(
	array(
		'name'   => 'Too deep',
		'blocks' => $too_deep_blocks,
	),
	'diagnostics',
	1,
	'post',
	array(),
	true
);

corsivo_layouts_assert(
	'invalid_blocks' === $rejections[ array_key_last( $rejections ) ]['reason'] &&
	'max_block_depth_exceeded' === $rejections[ array_key_last( $rejections ) ]['detail'],
	'Excessive block depth was not diagnosed.'
);

\Corsivo\Layouts\normalize_template(
	array(
		'name'   => 'Too many blocks',
		'blocks' => array_fill(
			0,
			\Corsivo\Layouts\MAX_BLOCKS_PER_TEMPLATE + 1,
			array( 'core/paragraph', array(), array() )
		),
	),
	'diagnostics',
	2,
	'post',
	array(),
	true
);

corsivo_layouts_assert(
	'invalid_blocks' === $rejections[ array_key_last( $rejections ) ]['reason'] &&
	'max_blocks_exceeded' === $rejections[ array_key_last( $rejections ) ]['detail'],
	'Excessive block count was not diagnosed.'
);

\Corsivo\Layouts\normalize_template(
	array(
		'name'   => 'Invalid attributes',
		'blocks' => array( array( 'core/paragraph', array( 'value' => NAN ), array() ) ),
	),
	'diagnostics',
	3,
	'post',
	array(),
	true
);

corsivo_layouts_assert(
	'invalid_blocks' === $rejections[ array_key_last( $rejections ) ]['reason'] &&
	'invalid_block_attributes' === $rejections[ array_key_last( $rejections ) ]['detail'],
	'Invalid block attributes were not diagnosed.'
);

$rejections = array();
$size_limited_collection = \Corsivo\Layouts\normalize_collection(
	array(
		'templates' => array(
			array(
				'name'        => 'Oversized description',
				'description' => str_repeat( 'x', \Corsivo\Layouts\MAX_TEMPLATE_BYTES ),
				'blocks'      => array(),
			),
			array(
				'name'   => 'Oversized editor JSON',
				'blocks' => array(
					array( 'core/paragraph', array( 'content' => str_repeat( '&', 50000 ) ), array() ),
				),
			),
			array( 'id' => 'small', 'name' => 'Small', 'blocks' => array() ),
		),
	),
	'diagnostics',
	'post',
	array(),
	true
);
corsivo_layouts_assert( array( 'small' ) === array_column( $size_limited_collection['templates'], 'id' ), 'Oversized templates were not filtered independently.' );
corsivo_layouts_assert(
	array( 'template_too_large', 'template_too_large' ) === array_column( $rejections, 'reason' ),
	'Oversized editor payloads were not diagnosed.'
);

$asset_issues = array();
$asset_issue_callback = static function ( $diagnostic ) use ( &$asset_issues ) {
	$asset_issues[] = $diagnostic;
};

add_action( 'corsivo_layouts_editor_asset_issue', $asset_issue_callback );

$missing_asset_file = wp_tempnam( 'corsivo-layouts-missing-asset.php' );
corsivo_layouts_assert( is_string( $missing_asset_file ), 'Missing asset fixture was not created.' );
wp_delete_file( $missing_asset_file );
\Corsivo\Layouts\load_editor_asset_metadata( $missing_asset_file );

$invalid_asset_file = wp_tempnam( 'corsivo-layouts-invalid-asset.php' );
corsivo_layouts_assert( is_string( $invalid_asset_file ), 'Invalid asset fixture was not created.' );
corsivo_layouts_assert(
	false !== file_put_contents(
		$invalid_asset_file,
		"<?php return array( 'dependencies' => 'invalid', 'version' => 'test' );"
	),
	'Invalid asset fixture was not written.'
);
\Corsivo\Layouts\load_editor_asset_metadata( $invalid_asset_file );
wp_delete_file( $invalid_asset_file );

$syntax_error_asset_file = wp_tempnam( 'corsivo-layouts-syntax-error-asset.php' );
corsivo_layouts_assert( is_string( $syntax_error_asset_file ), 'Syntax error asset fixture was not created.' );
corsivo_layouts_assert(
	false !== file_put_contents( $syntax_error_asset_file, '<?php return array(' ),
	'Syntax error asset fixture was not written.'
);
\Corsivo\Layouts\load_editor_asset_metadata( $syntax_error_asset_file );
wp_delete_file( $syntax_error_asset_file );

corsivo_layouts_assert(
	array( 'missing_asset_metadata', 'invalid_asset_metadata', 'invalid_asset_metadata' ) === array_column( $asset_issues, 'reason' ),
	'Editor asset issues were not diagnosed.'
);
corsivo_layouts_assert(
	is_array( \Corsivo\Layouts\editor_asset_metadata() ),
	'Valid editor asset metadata was rejected.'
);

$previous_screen = get_current_screen();
$editor_capabilities_callback = static function ( $all_capabilities, $required_capabilities ) {
	foreach ( $required_capabilities as $required_capability ) {
		$all_capabilities[ $required_capability ] = true;
	}

	return $all_capabilities;
};
$editor_templates_callback = static function ( $collections ) {
	$collections['post'] = array(
		'templates' => array(
			array(
				'id'     => 'asset-smoke',
				'name'   => 'Asset smoke',
				'blocks' => array(),
			),
		),
	);

	return $collections;
};

set_current_screen( 'post' );
add_filter( 'user_has_cap', $editor_capabilities_callback, 10, 2 );
add_filter( 'corsivo_layouts_templates', $editor_templates_callback );

\Corsivo\Layouts\enqueue_editor_assets();

$registered_editor_style = wp_styles()->registered[ \Corsivo\Layouts\SCRIPT_HANDLE ] ?? null;

corsivo_layouts_assert(
	wp_script_is( \Corsivo\Layouts\SCRIPT_HANDLE, 'enqueued' ),
	'Editor script was not enqueued.'
);
corsivo_layouts_assert(
	wp_style_is( \Corsivo\Layouts\SCRIPT_HANDLE, 'enqueued' ),
	'Editor style was not enqueued.'
);
corsivo_layouts_assert(
	is_object( $registered_editor_style ) &&
	'replace' === ( $registered_editor_style->extra['rtl'] ?? null ),
	'Editor style did not register the RTL replacement.'
);

remove_filter( 'user_has_cap', $editor_capabilities_callback, 10 );
remove_filter( 'corsivo_layouts_templates', $editor_templates_callback );
wp_dequeue_script( \Corsivo\Layouts\SCRIPT_HANDLE );
wp_deregister_script( \Corsivo\Layouts\SCRIPT_HANDLE );
wp_dequeue_style( \Corsivo\Layouts\SCRIPT_HANDLE );
wp_deregister_style( \Corsivo\Layouts\SCRIPT_HANDLE );
set_current_screen( $previous_screen instanceof WP_Screen ? $previous_screen->id : '' );

remove_action( 'corsivo_layouts_editor_asset_issue', $asset_issue_callback );

$rejections = array();

$isolated_callback = static function ( $collections ) {
	$collections['post'] = array(
		'inherit_all' => false,
		'templates'   => array(
			array(
				'id'            => 'isolated',
				'name'          => 'Isolated',
				'page_template' => '',
				'blocks'        => array( array( 'core/paragraph', array(), array() ) ),
			),
		),
	);

	return $collections;
};
$shared_callback = static function ( $collections ) {
	$collections['all'] = array(
		'open_on_new_post' => true,
		'templates'        => array(
			array(
				'name'   => 'Invalid shared',
				'blocks' => 'invalid',
			),
		),
	);

	return $collections;
};

add_filter( 'corsivo_layouts_templates', $isolated_callback );
add_filter( 'corsivo_layouts_templates', $shared_callback, 20 );

$isolated_configuration = \Corsivo\Layouts\editor_configuration( 'post', $fixture_post );

corsivo_layouts_assert( false === $isolated_configuration['openOnNewPost'], 'Shared auto-open ignored inherit_all.' );
corsivo_layouts_assert(
	1 === count( $isolated_configuration['templates'] ),
	'inherit_all did not exclude shared layouts.'
);
corsivo_layouts_assert(
	'' === $isolated_configuration['templates'][0]['page_template'],
	'Default page template was lost.'
);
corsivo_layouts_assert( array() === $rejections, 'Excluded shared layouts were normalized.' );

remove_filter( 'corsivo_layouts_templates', $isolated_callback );
remove_filter( 'corsivo_layouts_templates', $shared_callback, 20 );

$inherited_open_callback = static function ( $collections ) {
	$collections['post'] = array(
		'templates' => array(
			array(
				'id'     => 'inherited-open',
				'name'   => 'Inherited open',
				'blocks' => array(),
			),
		),
	);
	$collections['all']  = array(
		'open_on_new_post' => true,
		'templates'        => array(),
	);

	return $collections;
};

add_filter( 'corsivo_layouts_templates', $inherited_open_callback );

$inherited_open_configuration = \Corsivo\Layouts\editor_configuration( 'post', $fixture_post );

corsivo_layouts_assert(
	true === $inherited_open_configuration['openOnNewPost'],
	'Shared auto-open fallback was not inherited.'
);

remove_filter( 'corsivo_layouts_templates', $inherited_open_callback );

$fixture_deleted = (bool) wp_delete_post( $fixture_post_id, true );

echo "Corsivo Layouts runtime smoke test passed.\n";
