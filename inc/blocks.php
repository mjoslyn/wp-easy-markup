<?php
/**
 * Which block a comment is on.
 *
 * WordPress blocks have no saved IDs, so a block's ID is its place in the page content: b1, b2, ...
 * counting every block (inner blocks too) in order, as parse_blocks() reads the saved content. When a
 * person who may comment views the page, the page content's blocks are marked as they render
 * (data-em-block="b7" data-em-type="core/paragraph" on the block's outer tag), with the same numbers.
 * A comment also keeps the block's first words, so a comment can still find its block after edits
 * have moved the numbers (the page script and the editor sidebar check the words).
 *
 * Only the page's own content is numbered: not the header, footer or template, and not the inside of a
 * synced pattern or anything another post's content brings in (a Query Loop's excerpts). Rendering is
 * followed down the saved block tree: a rendered block is matched to the next saved block of the same
 * name among its parent's saved children, skipping saved blocks that didn't render (hidden by a
 * plugin, say). A rendered block with no saved match, and everything inside it, gets no number.
 * Each pass of the_content keeps its own state, so a pass run inside another (an excerpt, a pattern)
 * leaves the outer one's numbering alone.
 *
 * @package EasyMarkup
 */

defined( 'ABSPATH' ) || exit;

/**
 * A block's own words, from its saved markup (inner blocks not included).
 *
 * @param array $block Parsed block.
 * @return string
 */
function easy_markup_block_words( array $block ): string {
	$html = implode( ' ', array_filter( (array) ( $block['innerContent'] ?? array() ), 'is_string' ) );
	return mb_substr( trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES ) ) ), 0, EASY_MARKUP_QUOTE_MAX );
}

/**
 * The saved content's blocks in order: array( 'b1' => array( 'type' => ..., 'words' => ... ), ... ).
 *
 * @param int $post_id Page ID.
 * @return array
 */
function easy_markup_blocks_of( int $post_id ): array {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return array();
	}
	$out  = array();
	$n    = 0;
	$walk = function ( array $blocks ) use ( &$walk, &$out, &$n ) {
		foreach ( $blocks as $b ) {
			if ( empty( $b['blockName'] ) ) {
				continue; // Whitespace between blocks.
			}
			++$n;
			$out[ 'b' . $n ] = array(
				'type'  => $b['blockName'],
				'words' => easy_markup_block_words( $b ),
			);
			if ( ! empty( $b['innerBlocks'] ) ) {
				$walk( $b['innerBlocks'] );
			}
		}
	};
	$walk( parse_blocks( $post->post_content ) );
	return $out;
}

/**
 * The saved content's blocks as a tree, numbered as easy_markup_blocks_of() numbers them.
 *
 * @param array $blocks Parsed blocks.
 * @param int   $n      The last number given.
 * @return array[] Each array( 'name' => ..., 'id' => 'b7', 'kids' => array( ... ) ).
 */
function easy_markup_block_tree( array $blocks, int &$n = 0 ): array {
	$out = array();
	foreach ( $blocks as $b ) {
		if ( empty( $b['blockName'] ) ) {
			continue;
		}
		++$n;
		$node         = array(
			'name' => $b['blockName'],
			'id'   => 'b' . $n,
		);
		$node['kids'] = easy_markup_block_tree( (array) ( $b['innerBlocks'] ?? array() ), $n );
		$out[]        = $node;
	}
	return $out;
}

/**
 * One entry per the_content pass under way, innermost last: null for a pass that isn't numbered, or
 * array( 'frames' => array( array( 'kids' => saved blocks to match, 'pos' => next to try, 'seq' => ... ) ) ).
 */
$GLOBALS['easy_markup_passes'] = array();
/** Tags each numbered pass's rendered blocks, so the end of a block finds its frame. */
$GLOBALS['easy_markup_seq'] = 0;

add_filter(
	'the_content',
	function ( $content ) {
		// do_blocks runs at priority 9. Number only the main page's content, for people who may comment.
		// Every pass of the main page's content starts at b1, so an SEO plugin reading the content for a
		// description first doesn't throw the page's numbers off. Every pass pushes an entry and priority
		// 10 pops it, so passes nested inside this one (excerpts) don't end it.
		$id    = (int) get_the_ID();
		$state = null;
		if ( is_singular() && $id && (int) get_queried_object_id() === $id && easy_markup_can_comment( $id ) ) {
			$post  = get_post( $id );
			$state = array(
				'frames' => array(
					array(
						'kids' => easy_markup_block_tree( parse_blocks( (string) $post->post_content ) ),
						'pos'  => 0,
						'seq'  => 0,
					),
				),
			);
		}
		$GLOBALS['easy_markup_passes'][] = $state;
		return $content;
	},
	8
);

add_filter(
	'the_content',
	function ( $content ) {
		array_pop( $GLOBALS['easy_markup_passes'] );
		return $content;
	},
	10
);

add_filter(
	'render_block_data',
	function ( $parsed ) {
		$passes = &$GLOBALS['easy_markup_passes'];
		$last   = array_key_last( $passes );
		if ( null === $last || ! $passes[ $last ] || empty( $parsed['blockName'] ) ) {
			return $parsed;
		}
		$frames = &$passes[ $last ]['frames'];
		$top    = &$frames[ count( $frames ) - 1 ];
		$kids   = array();
		$count  = count( $top['kids'] );
		for ( $k = $top['pos']; $k < $count; $k++ ) {
			if ( $top['kids'][ $k ]['name'] === $parsed['blockName'] ) {
				$top['pos']                   = $k + 1;
				$parsed['attrs']['__emBlock'] = $top['kids'][ $k ]['id'];
				$kids                         = $top['kids'][ $k ]['kids'];
				break;
			}
		}
		unset( $top );
		// The block's inner blocks are matched among its own saved children (none if it had no match).
		$seq                          = ++$GLOBALS['easy_markup_seq'];
		$parsed['attrs']['__emFrame'] = $seq;
		$frames[]                     = array(
			'kids' => $kids,
			'pos'  => 0,
			'seq'  => $seq,
		);
		return $parsed;
	}
);

add_filter(
	'render_block',
	function ( $html, $block ) {
		$seq = (int) ( $block['attrs']['__emFrame'] ?? 0 );
		if ( $seq ) {
			$passes = &$GLOBALS['easy_markup_passes'];
			$last   = array_key_last( $passes );
			if ( null !== $last && $passes[ $last ] ) {
				$frames = &$passes[ $last ]['frames'];
				$at     = array_search( $seq, array_column( $frames, 'seq' ), true );
				if ( false !== $at && $at > 0 ) {
					array_splice( $frames, $at );
				}
			}
		}
		$id = $block['attrs']['__emBlock'] ?? '';
		if ( ! $id || '' === trim( (string) $html ) ) {
			return $html;
		}
		$p = new WP_HTML_Tag_Processor( $html );
		if ( ! $p->next_tag() ) {
			return $html;
		}
		$p->set_attribute( 'data-em-block', $id );
		$p->set_attribute( 'data-em-type', (string) $block['blockName'] );
		return $p->get_updated_html();
	},
	10,
	2
);
