<?php
/**
 * PM_Designer_Art — bundled clip-art catalog for the Add Art panel.
 *
 * Day 6 of the §0 plan. Ships 12 monochrome SVGs as inline strings so the
 * library has zero filesystem dependency (no /assets/art/ directory to keep
 * in sync) and is one-shot localised into `window.PMDesigner.artCatalog`.
 *
 * Each item's `svg` uses `fill="currentColor"` on the root element so fabric
 * paints the parsed paths with our default ink color at add time, and the
 * Phase-6 (2026-06-03) Edit Art view can recolor each one via the shared
 * 9-swatch palette by re-painting fills on the resulting fabric object(s).
 *
 * Icon paths refreshed 2026-06-03 — original hand-written paths read as
 * abstract shapes ("crown that looks like a comb"). Replaced with paths in
 * the Heroicons v2 (solid) visual style (MIT, Tailwind Labs, see
 * https://heroicons.com/) — single-path fill-only icons at 24×24 viewBox
 * so recolor stays uniform and the icons are recognisable.
 *
 * Adding to the catalog: append an entry to {@see self::catalog()} — no other
 * code touches the list, the JS reads it straight off the localised dict.
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static art-library catalog.
 */
final class PM_Designer_Art {

	/**
	 * Default fill applied when the popover thumb is rendered. Customer
	 * recolors via the Edit Art view after add — this just controls how the
	 * thumb appears in the Add Art picker.
	 */
	public const DEFAULT_FILL = '#1a1a1a';

	/**
	 * Return the full catalog. List is intentionally static + hand-written
	 * for the MVP — easy to audit, no licence dance at runtime, no font
	 * dependency. All 12 icons are 24×24 viewBox, fill-only (no strokes),
	 * single-path where possible so the Phase-6 recolor walks one node.
	 *
	 * @return array<int,array{id:string,name:string,svg:string}>
	 */
	public static function catalog(): array {
		return array(
			array(
				'id'   => 'star',
				'name' => __( 'Star', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M10.788 3.21c.448-1.077 1.976-1.077 2.424 0l2.082 5.007 5.404.433c1.164.093 1.636 1.545.749 2.305l-4.117 3.527 1.257 5.273c.271 1.136-.964 2.033-1.96 1.425L12 18.354 7.373 21.18c-.996.608-2.231-.29-1.96-1.425l1.257-5.273-4.117-3.527c-.887-.76-.415-2.212.749-2.305l5.404-.433 2.082-5.006z" clip-rule="evenodd"/></svg>',
			),
			array(
				'id'   => 'heart',
				'name' => __( 'Heart', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M11.645 20.91l-.007-.003-.022-.012a15.247 15.247 0 0 1-.383-.218 25.18 25.18 0 0 1-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0 1 12 5.052 5.5 5.5 0 0 1 16.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 0 1-4.244 3.17 15.247 15.247 0 0 1-.383.219l-.022.012-.007.004-.003.001a.752.752 0 0 1-.704 0l-.003-.001z"/></svg>',
			),
			array(
				'id'   => 'lightning',
				'name' => __( 'Lightning', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M14.615 1.595a.75.75 0 0 1 .359.852L12.982 9.75h7.268a.75.75 0 0 1 .548 1.262l-10.5 11.25a.75.75 0 0 1-1.272-.71l1.992-7.302H3.75a.75.75 0 0 1-.548-1.262l10.5-11.25a.75.75 0 0 1 .913-.143z" clip-rule="evenodd"/></svg>',
			),
			array(
				'id'   => 'crown',
				'name' => __( 'Crown', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M2.25 7.5a.75.75 0 0 1 1.2-.6L7.5 9.94l3.55-5.33a1.125 1.125 0 0 1 1.9 0L16.5 9.94l4.05-3.04a.75.75 0 0 1 1.2.6v9.75a3 3 0 0 1-3 3H5.25a3 3 0 0 1-3-3V7.5zM4.5 21.75a.75.75 0 0 1 .75-.75h13.5a.75.75 0 0 1 0 1.5H5.25a.75.75 0 0 1-.75-.75z" clip-rule="evenodd"/></svg>',
			),
			array(
				'id'   => 'sun',
				'name' => __( 'Sun', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.25a.75.75 0 0 1 .75.75v2.25a.75.75 0 0 1-1.5 0V3a.75.75 0 0 1 .75-.75zM7.5 12a4.5 4.5 0 1 1 9 0 4.5 4.5 0 0 1-9 0zM18.894 6.166a.75.75 0 0 0-1.06-1.06l-1.591 1.59a.75.75 0 1 0 1.06 1.061l1.591-1.59zM21.75 12a.75.75 0 0 1-.75.75h-2.25a.75.75 0 0 1 0-1.5H21a.75.75 0 0 1 .75.75zM17.834 18.894a.75.75 0 0 0 1.06-1.06l-1.59-1.591a.75.75 0 1 0-1.061 1.06l1.59 1.591zM12 18a.75.75 0 0 1 .75.75V21a.75.75 0 0 1-1.5 0v-2.25A.75.75 0 0 1 12 18zM7.758 17.303a.75.75 0 0 0-1.061-1.06l-1.591 1.59a.75.75 0 0 0 1.06 1.061l1.591-1.59zM6 12a.75.75 0 0 1-.75.75H3a.75.75 0 0 1 0-1.5h2.25A.75.75 0 0 1 6 12zM6.697 7.757a.75.75 0 0 0 1.06-1.06l-1.59-1.591a.75.75 0 0 0-1.061 1.06l1.59 1.591z"/></svg>',
			),
			array(
				'id'   => 'moon',
				'name' => __( 'Crescent moon', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M9.528 1.718a.75.75 0 0 1 .162.819A8.97 8.97 0 0 0 9 6a9 9 0 0 0 9 9 8.97 8.97 0 0 0 3.463-.69.75.75 0 0 1 .981.98 10.503 10.503 0 0 1-9.694 6.46c-5.799 0-10.5-4.701-10.5-10.5 0-4.368 2.667-8.112 6.46-9.694a.75.75 0 0 1 .818.162z" clip-rule="evenodd"/></svg>',
			),
			array(
				'id'   => 'cloud',
				'name' => __( 'Cloud', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M4.5 9.75a6 6 0 0 1 11.573-2.226 3.75 3.75 0 0 1 4.133 4.303A4.5 4.5 0 0 1 18 20.25H6.75a5.25 5.25 0 0 1-2.23-10.004 6.072 6.072 0 0 1-.02-.496z"/></svg>',
			),
			array(
				'id'   => 'flame',
				'name' => __( 'Flame', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M12.963 2.286a.75.75 0 0 0-1.071-.136 9.742 9.742 0 0 0-3.539 6.177A7.547 7.547 0 0 1 6.648 6.61a.75.75 0 0 0-1.152-.082A9 9 0 1 0 15.68 4.534a7.46 7.46 0 0 1-2.717-2.248zM15.75 14.25a3.75 3.75 0 1 1-7.313-1.172c.628.465 1.35.81 2.133 1a5.99 5.99 0 0 1 1.925-3.547 3.75 3.75 0 0 1 3.255 3.72z" clip-rule="evenodd"/></svg>',
			),
			array(
				'id'   => 'music-note',
				'name' => __( 'Music note', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M19.952 1.651a.75.75 0 0 1 .298.599V16.303a3 3 0 0 1-2.176 2.884l-1.32.377a2.553 2.553 0 1 1-1.403-4.909l2.311-.66a1.5 1.5 0 0 0 1.088-1.442V6.994l-9 2.572v9.737a3 3 0 0 1-2.176 2.884l-1.32.377a2.553 2.553 0 1 1-1.402-4.909l2.31-.66a1.5 1.5 0 0 0 1.088-1.442V5.25a.75.75 0 0 1 .544-.721l10.5-3a.75.75 0 0 1 .658.122z" clip-rule="evenodd"/></svg>',
			),
			array(
				'id'   => 'trophy',
				'name' => __( 'Trophy', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.166 2.621v.858c-1.035.148-2.059.33-3.071.543a.75.75 0 0 0-.584.859 6.753 6.753 0 0 0 6.138 5.6 6.73 6.73 0 0 0 2.743 1.346A6.707 6.707 0 0 1 9.279 15H8.54c-1.036 0-1.875.84-1.875 1.875V19.5h-.75a2.25 2.25 0 0 0-2.25 2.25c0 .414.336.75.75.75h15a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-2.25-2.25h-.75v-2.625c0-1.036-.84-1.875-1.875-1.875h-.739a6.706 6.706 0 0 1-1.112-3.173 6.73 6.73 0 0 0 2.743-1.347 6.753 6.753 0 0 0 6.139-5.6.75.75 0 0 0-.585-.858 47.077 47.077 0 0 0-3.07-.543V2.62a.75.75 0 0 0-.658-.744 49.22 49.22 0 0 0-6.093-.377c-2.063 0-4.096.128-6.093.377a.75.75 0 0 0-.657.744zm0 2.629c0 1.196.312 2.32.857 3.294A5.266 5.266 0 0 1 3.16 5.337a45.6 45.6 0 0 1 2.006-.343v.256zm13.5 0v-.256c.674.1 1.343.214 2.006.343a5.265 5.265 0 0 1-2.863 3.207 6.72 6.72 0 0 0 .857-3.294z" clip-rule="evenodd"/></svg>',
			),
			array(
				'id'   => 'smiley',
				'name' => __( 'Smiley', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M12 2.25c-5.385 0-9.75 4.365-9.75 9.75s4.365 9.75 9.75 9.75 9.75-4.365 9.75-9.75S17.385 2.25 12 2.25zM8.25 9.75a1.125 1.125 0 1 0 0 2.25 1.125 1.125 0 0 0 0-2.25zM15.75 9.75a1.125 1.125 0 1 0 0 2.25 1.125 1.125 0 0 0 0-2.25zM6.913 14.42a.75.75 0 0 1 1.067.04 5.247 5.247 0 0 0 8.04 0 .75.75 0 1 1 1.107 1.013 6.747 6.747 0 0 1-10.254 0 .75.75 0 0 1 .04-1.053z" clip-rule="evenodd"/></svg>',
			),
			array(
				'id'   => 'arrow-right',
				'name' => __( 'Arrow', 'pm-designer' ),
				'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M12.97 3.97a.75.75 0 0 1 1.06 0l7.5 7.5a.75.75 0 0 1 0 1.06l-7.5 7.5a.75.75 0 1 1-1.06-1.06l6.22-6.22H3a.75.75 0 0 1 0-1.5h16.19l-6.22-6.22a.75.75 0 0 1 0-1.06z" clip-rule="evenodd"/></svg>',
			),
		);
	}

	/**
	 * Return the catalog in the shape the JS expects (data URI thumbnail
	 * for the Add Art popover + raw SVG string for fabric.loadSVGFromString).
	 *
	 * Thumb encoding switched 2026-06-03 from `;utf8,` + rawurlencode (which
	 * over-encoded SVG path data and silently failed for some paths — moon
	 * tile rendered blank) to base64. Base64 has no character-escape edge
	 * cases and adds ~33% byte overhead, which is negligible for the
	 * ~200-byte thumb payloads.
	 *
	 * The `currentColor → DEFAULT_FILL` substitution is applied to BOTH the
	 * thumb AND the SVG handed to fabric. Fabric.js 5.3 has no handling for
	 * `currentColor` (it stores the literal string as the fill, which the
	 * canvas paints black by default) — so the Phase-6 multi-color recolor
	 * never saw a parsable hex on the resulting path/group and rendered
	 * "No colors detected for this clipart". Substituting up front means the
	 * JS-facing catalog uses real hex colors everywhere; `currentColor`
	 * stays an authoring convention inside {@see self::catalog()} only.
	 *
	 * @return array<int,array{id:string,name:string,svg:string,thumb:string}>
	 */
	public static function catalog_for_js(): array {
		$out = array();
		foreach ( self::catalog() as $item ) {
			$svg   = str_replace( 'currentColor', self::DEFAULT_FILL, $item['svg'] );
			$out[] = array(
				'id'    => $item['id'],
				'name'  => $item['name'],
				'svg'   => $svg,
				'thumb' => 'data:image/svg+xml;base64,' . base64_encode( $svg ),
			);
		}
		return $out;
	}
}
