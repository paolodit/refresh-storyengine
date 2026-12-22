<?php
/**
 * Small bundled set of Lucide-compatible editorial icons.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IconRegistry {
	public static function render( $name ) {
		$icons = self::icons();
		$name  = sanitize_key( $name );
		if ( ! isset( $icons[ $name ] ) ) {
			$name = 'sparkles';
		}

		return '<span class="rse-icon rse-icon--' . esc_attr( $name ) . '" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $icons[ $name ] . '</svg></span>';
	}

	public static function for_index( $index ) {
		$names = array( 'compass', 'layers', 'shield_check', 'route', 'chart', 'sparkles' );
		return $names[ absint( $index ) % count( $names ) ];
	}

	public static function for_content( $title, $body = '', $index = 0 ) {
		$title_text = strtolower( wp_strip_all_tags( (string) $title ) );
		$body_text  = strtolower( wp_strip_all_tags( (string) $body ) );
		$map = array(
			'we know where|visibility|line of sight|inventory|discover' => 'eye',
			'human|people|reviewer|staff'                    => 'users',
			'sensitive|confidential|privacy|within our environment' => 'key',
			'supplier|third.party|vendor'                    => 'package',
			'perform|quality|deterioration|outcome'           => 'chart',
			'proof|assurance|test|evidence|reviewed'     => 'clipboard_check',
			'permission|access|credential|reach'         => 'key',
			'purpose|task|objective|asked to'            => 'target',
			'product|tool|named system'                  => 'package',
			'autonomy|authority|human intervention'      => 'sliders',
			'trigger|start|submit|input'             => 'play',
			'context|history|knowledge|source|truth'  => 'database',
			'judge|decision|check|risk|approval'      => 'shield_check',
			'owner|person|team|recipient|assign'      => 'users',
			'route|path|workflow|process|handover|flow' => 'route',
			'output|document|report|record|quote'     => 'file_text',
			'email|inbox|enquiry|message|reply'       => 'mail',
			'time|late|schedule|frequency'            => 'clock',
			'automat|agent|ai|assist'                 => 'cpu',
			'data|information|metric|score|measure'   => 'database',
			'layer|framework|system|structure'        => 'layers',
			'idea|clarity|simpl|opportunity'          => 'lightbulb',
		);

		foreach ( array( $title_text, $body_text ) as $text ) {
			foreach ( $map as $pattern => $icon ) {
				if ( preg_match( '/(?:' . $pattern . ')/i', $text ) ) {
					return $icon;
				}
			}
		}

		return self::for_index( $index );
	}

	private static function icons() {
		return array(
			'compass'      => '<circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/>',
			'layers'       => '<path d="m12 2 10 5-10 5L2 7l10-5Z"/><path d="m2 12 10 5 10-5"/><path d="m2 17 10 5 10-5"/>',
			'shield_check' => '<path d="M20 13c0 5-3.5 7.5-8 9-4.5-1.5-8-4-8-9V5l8-3 8 3v8Z"/><path d="m9 12 2 2 4-4"/>',
			'route'        => '<circle cx="6" cy="19" r="3"/><path d="M9 19h3.5a3.5 3.5 0 0 0 0-7h-1a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/>',
			'chart'        => '<path d="M3 3v18h18"/><path d="m7 16 4-5 4 3 5-7"/>',
			'sparkles'     => '<path d="m12 3-1.9 5.1L5 10l5.1 1.9L12 17l1.9-5.1L19 10l-5.1-1.9L12 3Z"/><path d="M5 3v4"/><path d="M3 5h4"/><path d="M19 17v4"/><path d="M17 19h4"/>',
			'play'         => '<circle cx="12" cy="12" r="10"/><path d="m10 8 6 4-6 4V8Z"/>',
			'database'     => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
			'users'        => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
			'file_text'    => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M8 13h8"/><path d="M8 17h8"/><path d="M8 9h2"/>',
			'mail'         => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
			'clock'        => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
			'cpu'          => '<rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 1v3"/><path d="M15 1v3"/><path d="M9 20v3"/><path d="M15 20v3"/><path d="M20 9h3"/><path d="M20 14h3"/><path d="M1 9h3"/><path d="M1 14h3"/>',
			'lightbulb'    => '<path d="M9 18h6"/><path d="M10 22h4"/><path d="M15.09 14c.18-1.12.66-1.77 1.41-2.5A6.5 6.5 0 1 0 7.5 11.5C8.24 12.23 8.73 12.88 8.91 14"/>',
			'eye'          => '<path d="M2.06 12.35a1 1 0 0 1 0-.7C3.77 7.6 7.55 5 12 5c4.45 0 8.23 2.6 9.94 6.65a1 1 0 0 1 0 .7C20.23 16.4 16.45 19 12 19c-4.45 0-8.23-2.6-9.94-6.65Z"/><circle cx="12" cy="12" r="3"/>',
			'clipboard_check' => '<rect width="16" height="18" x="4" y="4" rx="2"/><path d="M9 4.5V3a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v1.5"/><path d="m9 13 2 2 4-4"/>',
			'key'          => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/>',
			'target'       => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
			'package'      => '<path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
			'sliders'      => '<path d="M4 21v-7"/><path d="M4 10V3"/><path d="M12 21v-9"/><path d="M12 8V3"/><path d="M20 21v-5"/><path d="M20 12V3"/><path d="M1 14h6"/><path d="M9 8h6"/><path d="M17 16h6"/>',
		);
	}
}
