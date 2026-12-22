<?php
/**
 * Publication-quality checks for saved StoryEngine schemas.
 *
 * Schema validation answers whether a story is structurally safe to render.
 * This class answers the separate editorial question: is the rendered story
 * complete enough to publish?
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\AI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StoryQuality {
	const MAX_HEADING_WORDS = 20;
	const MAX_HEADING_CHARS = 140;
	const MAX_HERO_WORDS = 16;
	const MAX_HERO_CHARS = 120;

	/**
	 * Audit a complete story without mutating it.
	 *
	 * @param array $schema Story schema.
	 * @param bool  $require_editor_approval Whether unreviewed feature modules block publication.
	 * @return array
	 */
	public static function audit( $schema, $require_editor_approval = true ) {
		$blockers = array();
		$warnings = array();
		$modules  = isset( $schema['modules'] ) && is_array( $schema['modules'] ) ? $schema['modules'] : array();
		$active   = array();
		$visuals  = 0;
		$unapproved = array();

		if ( empty( $modules ) ) {
			$blockers[] = self::issue( 'missing_modules', '', 'The story has no renderable modules.' );
		}

		foreach ( $modules as $index => $module ) {
			if ( ! is_array( $module ) || ! empty( $module['disabled'] ) || 'rejected' === self::scalar( $module, 'approval_status' ) ) {
				continue;
			}

			$id   = self::scalar( $module, 'id' );
			$id   = $id ? $id : '#' . $index;
			$type = self::scalar( $module, 'type' );
			$active[] = $module;

			if ( ! in_array( $type, array( 'editorial_hero', 'standfirst', 'editorial_text', 'cta_band' ), true ) ) {
				++$visuals;
				if ( $require_editor_approval && 'approved' !== self::scalar( $module, 'approval_status' ) ) {
					$unapproved[] = $id;
				}
			}

			$heading = self::primary_heading( $module );
			if ( $heading ) {
				$max_words = 'editorial_hero' === $type ? self::MAX_HERO_WORDS : self::MAX_HEADING_WORDS;
				$max_chars = 'editorial_hero' === $type ? self::MAX_HERO_CHARS : self::MAX_HEADING_CHARS;
				if ( self::word_count( $heading ) > $max_words || self::text_length( $heading ) > $max_chars ) {
					$issue = self::issue( 'long_heading', $id, sprintf( 'Heading is too long for its display treatment (%d words, %d characters).', self::word_count( $heading ), self::text_length( $heading ) ) );
					if ( ! empty( $module['source_preserved'] ) ) {
						// The renderer safely moves overflow back into reading copy for legacy
						// stories; future plans are normalized before they are saved.
						$warnings[] = $issue;
					} else {
						$blockers[] = $issue;
					}
				}
			}

			if ( empty( $module['source_preserved'] ) ) {
				foreach ( self::reader_values( $module ) as $value ) {
					if ( self::is_placeholder( $value ) ) {
						$blockers[] = self::issue( 'placeholder_copy', $id, 'Reader-facing placeholder or production copy remains in this module.' );
						break;
					}
				}
			}

			if ( 'evidence_band' === $type ) {
				self::audit_metric_items( $module, 'items', $id, $blockers );
			}
			if ( 'data_visual' === $type && ! self::is_matrix_data_visual( $module ) ) {
				self::audit_metric_items( $module, 'points', $id, $blockers );
			}
			if ( 'comparison_split' === $type ) {
				foreach ( array( 'left', 'right' ) as $side ) {
					$item = isset( $module[ $side ] ) && is_array( $module[ $side ] ) ? $module[ $side ] : array();
					if ( '' === self::item_scalar( $item, array( 'title', 'heading', 'label' ) ) || '' === self::item_scalar( $item, array( 'body', 'description', 'text', 'summary' ) ) ) {
						$blockers[] = self::issue( 'incomplete_comparison', $id, sprintf( 'The %s comparison panel needs both a title and explanatory copy.', $side ) );
					}
				}
			}
			if ( 'cta_band' === $type && ( '' === self::scalar( $module, 'button_text' ) || '' === self::scalar( $module, 'button_url' ) || '#' === self::scalar( $module, 'button_url' ) ) ) {
				$warnings[] = self::issue( 'missing_cta_action', $id, 'The CTA has no usable button destination.' );
			}
			if ( in_array( $type, array( 'framework_cards', 'diagram_model', 'comparison_split', 'scrollpoints', 'timeline', 'key_takeaway' ), true ) && ! empty( $module['asset_ids'] ) ) {
				$warnings[] = self::issue( 'native_module_media', $id, 'This native information-design module should not create an external media decision.' );
			}

			if ( ! empty( $module['source_preserved'] ) && isset( $module['body'] ) && self::word_count( strip_tags( (string) $module['body'] ) ) > 900 ) {
				$warnings[] = self::issue( 'dense_source_section', $id, 'This reading section exceeds 900 words and should be checked for pacing.' );
			}
		}

		if ( $unapproved ) {
			$preview = implode( ', ', array_slice( $unapproved, 0, 4 ) );
			if ( count( $unapproved ) > 4 ) {
				$preview .= ', …';
			}
			$blockers[] = self::issue( 'unapproved_features', '', sprintf( '%d feature module(s) still need editorial approval: %s', count( $unapproved ), $preview ) );
		}

		if ( count( $active ) > 32 ) {
			$warnings[] = self::issue( 'long_story', '', sprintf( 'The story contains %d active modules; check that every feature earns its reading time.', count( $active ) ) );
		}
		if ( $visuals > 8 ) {
			$warnings[] = self::issue( 'feature_density', '', sprintf( 'The story contains %d feature modules. Keep at most eight and check which ones help a reader.', $visuals ) );
		}

		$coverage = isset( $schema['plan']['source_coverage'] ) && is_array( $schema['plan']['source_coverage'] ) ? $schema['plan']['source_coverage'] : array();
		$missing  = isset( $coverage['missing_paragraph_ids'] ) && is_array( $coverage['missing_paragraph_ids'] ) ? array_values( array_filter( $coverage['missing_paragraph_ids'], 'is_scalar' ) ) : array();
		if ( $missing || ( isset( $coverage['coverage_percent'] ) && floatval( $coverage['coverage_percent'] ) < 100 ) ) {
			$blockers[] = self::issue( 'incomplete_source_coverage', '', sprintf( 'The source spine omits %d source block(s): %s', count( $missing ), implode( ', ', array_slice( $missing, 0, 8 ) ) ) );
		}

		return array(
			'ready'    => empty( $blockers ),
			'blockers' => self::unique_issues( $blockers ),
			'warnings' => self::unique_issues( $warnings ),
			'counts'   => array(
				'active_modules'      => count( $active ),
				'feature_modules'     => $visuals,
				'unapproved_features' => count( $unapproved ),
			),
		);
	}

	private static function audit_metric_items( $module, $field, $module_id, &$blockers ) {
		$items = isset( $module[ $field ] ) && is_array( $module[ $field ] ) ? $module[ $field ] : array();
		if ( empty( $items ) ) {
			$blockers[] = self::issue( 'missing_metric_items', $module_id, 'The data module contains no proof points.' );
			return;
		}

		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) || '' === self::metric_value( $item ) ) {
				$blockers[] = self::issue( 'missing_metric_value', $module_id, sprintf( 'Proof point %d has no visible value.', $index + 1 ) );
			}
		}
	}

	private static function is_matrix_data_visual( $module ) {
		if ( 'matrix' === self::scalar( $module, 'data_mode' ) || in_array( self::scalar( $module, 'presentation' ), array( 'principle_cards', 'decision_paths', 'editorial_matrix' ), true ) ) {
			return true;
		}

		$points = isset( $module['points'] ) && is_array( $module['points'] ) ? $module['points'] : array();
		if ( empty( $points ) ) {
			return false;
		}
		foreach ( $points as $point ) {
			if ( is_array( $point ) && '' !== self::metric_value( $point ) && ( '' !== self::scalar( $point, 'label' ) || '' !== self::scalar( $point, 'title' ) ) ) {
				return false;
			}
		}

		return true;
	}

	private static function metric_value( $item ) {
		foreach ( array( 'value', 'stat', 'metric', 'number' ) as $key ) {
			$value = self::scalar( $item, $key );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	private static function item_scalar( $item, $keys ) {
		foreach ( $keys as $key ) {
			$value = self::scalar( $item, $key );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	private static function primary_heading( $module ) {
		foreach ( array( 'heading', 'title' ) as $key ) {
			$value = self::scalar( $module, $key );
			if ( $value ) {
				return trim( strip_tags( $value ) );
			}
		}
		return '';
	}

	private static function reader_values( $module ) {
		$values = array();
		foreach ( array( 'heading', 'title', 'body', 'subtitle', 'quote', 'caption', 'notes', 'button_text' ) as $key ) {
			$value = self::scalar( $module, $key );
			if ( '' !== $value ) {
				$values[] = $value;
			}
		}

		foreach ( array( 'steps', 'panels', 'points', 'items', 'cards', 'nodes', 'callouts', 'left', 'right' ) as $field ) {
			if ( empty( $module[ $field ] ) || ! is_array( $module[ $field ] ) ) {
				continue;
			}
			$items = in_array( $field, array( 'left', 'right' ), true ) ? array( $module[ $field ] ) : $module[ $field ];
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				foreach ( array( 'title', 'heading', 'label', 'body', 'description', 'details', 'explanation', 'summary', 'text', 'note', 'notes', 'source_context' ) as $key ) {
					$value = self::scalar( $item, $key );
					if ( '' !== $value ) {
						$values[] = $value;
					}
				}
			}
		}

		return $values;
	}

	public static function is_placeholder( $value ) {
		$value = strtolower( trim( strip_tags( is_scalar( $value ) ? (string) $value : '' ) ) );
		if ( '' === $value ) {
			return false;
		}

		return (bool) preg_match( '/(?:\blorem ipsum\b|\bplaceholder\b|\breplace this\b|\bsource qualification required\b|\bproduction note\b|\bapproved image slot\b|\bcontains a heading only\b|^(?:todo|tbc|tk)\b)/i', $value );
	}

	private static function scalar( $item, $key ) {
		return isset( $item[ $key ] ) && is_scalar( $item[ $key ] ) ? trim( (string) $item[ $key ] ) : '';
	}

	private static function word_count( $value ) {
		$value = trim( preg_replace( '/\s+/u', ' ', strip_tags( (string) $value ) ) );
		return '' === $value ? 0 : count( preg_split( '/\s+/u', $value ) );
	}

	private static function text_length( $value ) {
		$value = strip_tags( (string) $value );
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}

	private static function issue( $code, $module_id, $message ) {
		return array(
			'code'      => $code,
			'module_id' => $module_id,
			'message'   => $message,
		);
	}

	private static function unique_issues( $issues ) {
		$unique = array();
		foreach ( $issues as $issue ) {
			$key = $issue['code'] . '|' . $issue['module_id'] . '|' . $issue['message'];
			$unique[ $key ] = $issue;
		}
		return array_values( $unique );
	}
}
