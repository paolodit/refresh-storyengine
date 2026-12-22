<?php
/**
 * Story schema validation and OpenAI schema generation.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\AI;

use Refresh\StoryEngine\Renderer\ModuleCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SchemaValidator {
	const VERSION = '0.4';
	const MAX_MODULES = 100;
	const MAX_ASSETS = 500;
	const MAX_COLLECTION_ITEMS = 5000;
	const MAX_TREE_DEPTH = 20;
	const MAX_TREE_NODES = 50000;
	const MAX_STRING_BYTES = 1048576;
	const MAX_TOTAL_STRING_BYTES = 8388608;

	public static function allowed_modules() {
		return ModuleCatalog::keys();
	}

	public static function validate( $schema ) {
		$errors = array();

		if ( ! is_array( $schema ) ) {
			return array(
				'valid'  => false,
				'errors' => array( 'Story schema must be a JSON object.' ),
			);
		}

		$nodes = 0;
		$string_bytes = 0;
		$tree_error = self::tree_error( $schema, 0, $nodes, $string_bytes );
		if ( $tree_error ) {
			return array(
				'valid'  => false,
				'errors' => array( $tree_error ),
			);
		}

		foreach ( array( 'version', 'meta', 'plan', 'modules', 'assets', 'style', 'safety' ) as $required_key ) {
			if ( ! array_key_exists( $required_key, $schema ) ) {
				$errors[] = 'Story schema is missing required key: ' . $required_key . '.';
			}
		}

		if ( array_key_exists( 'version', $schema ) && ! is_string( $schema['version'] ) ) {
			$errors[] = 'Story schema version must be a string.';
		}

		foreach ( array( 'meta', 'plan', 'modules', 'assets', 'style', 'safety' ) as $object_key ) {
			if ( array_key_exists( $object_key, $schema ) && ! is_array( $schema[ $object_key ] ) ) {
				$errors[] = 'Story schema key ' . $object_key . ' must be an object or array.';
			}
		}

		foreach ( array( 'source', 'art_direction' ) as $optional_object_key ) {
			if ( isset( $schema[ $optional_object_key ] ) && ! is_array( $schema[ $optional_object_key ] ) ) {
				$errors[] = 'Story schema key ' . $optional_object_key . ' must be an object.';
			}
		}

		if ( empty( $schema['modules'] ) || ! is_array( $schema['modules'] ) ) {
			$errors[] = 'Story schema must include a modules array.';
		}

		if ( isset( $schema['modules'] ) && is_array( $schema['modules'] ) ) {
			if ( count( $schema['modules'] ) > self::MAX_MODULES ) {
				$errors[] = 'Story schema exceeds the hard limit of ' . self::MAX_MODULES . ' modules.';
			}

			$module_ids = array();
			foreach ( $schema['modules'] as $index => $module ) {
				if ( ! is_array( $module ) ) {
					$errors[] = 'Module at index ' . $index . ' must be an object.';
					continue;
				}

				$canonical_module_id = isset( $module['id'] ) && is_string( $module['id'] ) ? sanitize_key( $module['id'] ) : '';
				if ( empty( $module['id'] ) || ! is_string( $module['id'] ) || ! $canonical_module_id ) {
					$errors[] = 'Module at index ' . $index . ' is missing an id.';
				} elseif ( isset( $module_ids[ $canonical_module_id ] ) ) {
					$errors[] = 'Module id ' . $module['id'] . ' is duplicated.';
				} else {
					$module_ids[ $canonical_module_id ] = true;
				}

				$module_label = isset( $module['id'] ) && is_string( $module['id'] ) ? $module['id'] : '#' . $index;
				if ( empty( $module['type'] ) || ! is_string( $module['type'] ) || ! in_array( $module['type'], self::allowed_modules(), true ) ) {
					$errors[] = 'Module ' . $module_label . ' has an unsupported type.';
					continue;
				}

				self::validate_scalar_fields(
					$module,
					array( 'id', 'type', 'heading', 'title', 'body', 'eyebrow', 'subtitle', 'author_note', 'quote', 'source', 'rationale', 'source_treatment', 'surface_tone', 'layout_variant', 'presentation', 'scene_role', 'scene_energy', 'transition_in', 'transition_out', 'previous_scene_role', 'next_scene_role', 'quote_position', 'caption', 'prompt', 'notes', 'button_text', 'button_url', 'approval_status', 'data_mode' ),
					'Module ' . $module_label,
					$errors
				);
				self::validate_array_fields(
					$module,
					array( 'source_paragraph_ids', 'asset_ids', 'steps', 'panels', 'points', 'items', 'cards', 'nodes', 'callouts', 'relationships', 'left', 'right', 'mobile', 'motion' ),
					'Module ' . $module_label,
					$errors
				);

				foreach ( array( 'source_paragraph_ids', 'asset_ids' ) as $id_list_key ) {
					if ( isset( $module[ $id_list_key ] ) && is_array( $module[ $id_list_key ] ) ) {
						self::validate_scalar_list( $module[ $id_list_key ], 'Module ' . $module_label . ' field ' . $id_list_key, $errors );
					}
				}

				foreach ( array( 'steps', 'panels', 'points', 'items', 'cards', 'nodes', 'callouts', 'relationships' ) as $collection_key ) {
					if ( isset( $module[ $collection_key ] ) && is_array( $module[ $collection_key ] ) ) {
						self::validate_item_collection( $module[ $collection_key ], 'Module ' . $module_label . ' field ' . $collection_key, $errors );
					}
				}

				foreach ( array( 'left', 'right' ) as $item_key ) {
					if ( isset( $module[ $item_key ] ) && is_array( $module[ $item_key ] ) ) {
						self::validate_item_fields( $module[ $item_key ], 'Module ' . $module_label . ' field ' . $item_key, $errors );
					}
				}
				if ( isset( $module['mobile'] ) && is_array( $module['mobile'] ) ) {
					self::validate_scalar_fields( $module['mobile'], array( 'fallback', 'behaviour', 'behavior' ), 'Module ' . $module_label . ' field mobile', $errors );
				}
				if ( isset( $module['motion'] ) && is_array( $module['motion'] ) ) {
					self::validate_scalar_fields( $module['motion'], array( 'preset', 'intensity' ), 'Module ' . $module_label . ' field motion', $errors );
				}

				$definition = ModuleCatalog::get( $module['type'] );
				if ( $definition ) {
					foreach ( $definition['required'] as $field ) {
						if ( ! array_key_exists( $field, $module ) || '' === $module[ $field ] || array() === $module[ $field ] ) {
							$errors[] = 'Module ' . $module_label . ' is missing required field: ' . $field . '.';
						}
					}
				}
			}
		}

		if ( isset( $schema['assets'] ) && is_array( $schema['assets'] ) ) {
			if ( count( $schema['assets'] ) > self::MAX_ASSETS ) {
				$errors[] = 'Story schema exceeds the hard limit of ' . self::MAX_ASSETS . ' assets.';
			}

			$asset_ids = array();
			foreach ( $schema['assets'] as $index => $asset ) {
				if ( ! is_array( $asset ) ) {
					$errors[] = 'Asset at index ' . $index . ' must be an object.';
					continue;
				}

				$canonical_asset_id = isset( $asset['id'] ) && is_string( $asset['id'] ) ? sanitize_key( $asset['id'] ) : '';
				if ( empty( $asset['id'] ) || ! is_string( $asset['id'] ) || ! $canonical_asset_id ) {
					$errors[] = 'Asset at index ' . $index . ' is missing an id.';
					continue;
				}

				if ( isset( $asset_ids[ $canonical_asset_id ] ) ) {
					$errors[] = 'Asset id ' . $asset['id'] . ' is duplicated.';
				}

				$asset_ids[ $canonical_asset_id ] = true;
				$asset_label = 'Asset ' . $asset['id'];
				self::validate_scalar_fields(
					$asset,
					array( 'id', 'label', 'type', 'status', 'role', 'alt', 'provider', 'url', 'thumbnail', 'attribution', 'creator', 'creator_url', 'source_url', 'provider_url', 'download_location', 'mime_type', 'title', 'caption', 'poster', 'embed_url', 'captions_url', 'captions_language', 'captions_label', 'query', 'generation_prompt', 'rationale', 'media_strategy', 'module_id', 'magnific_task_id', 'magnific_status', 'enhanced_by' ),
					$asset_label,
					$errors
				);

				foreach ( array( 'type', 'status', 'role', 'alt' ) as $required_asset_field ) {
					if ( ! array_key_exists( $required_asset_field, $asset ) || ! is_scalar( $asset[ $required_asset_field ] ) ) {
						$errors[] = $asset_label . ' has an invalid required field: ' . $required_asset_field . '.';
					}
				}

				// Remote assets can legitimately retain the legacy empty-string sentinel
				// until a WordPress attachment is created. Any populated value remains
				// strictly numeric.
				if ( isset( $asset['wp_media_id'] ) && '' !== $asset['wp_media_id'] && ( ! is_scalar( $asset['wp_media_id'] ) || ! is_numeric( $asset['wp_media_id'] ) ) ) {
					$errors[] = $asset_label . ' field wp_media_id must be numeric.';
				}
				// Legacy stories used an empty string before optimisation metadata became
				// a structured object. Preserve those stories without accepting arbitrary
				// non-object optimisation data.
				if ( isset( $asset['optimisation'] ) && '' !== $asset['optimisation'] && ! is_array( $asset['optimisation'] ) ) {
					$errors[] = $asset_label . ' field optimisation must be an object.';
				}
			}
		}

		if ( isset( $schema['meta'] ) && is_array( $schema['meta'] ) ) {
			self::validate_scalar_fields( $schema['meta'], array( 'title', 'slug', 'summary', 'reader_promise' ), 'Story meta', $errors );
		}
		if ( isset( $schema['style'] ) && is_array( $schema['style'] ) ) {
			self::validate_scalar_fields( $schema['style'], array( 'theme', 'motion_intensity', 'brand_preset', 'accent_colour', 'secondary_colour', 'background_colour', 'surface_colour', 'text_colour', 'muted_colour', 'highlight_colour', 'gradient_start_colour', 'gradient_end_colour', 'font_stack', 'display_font_stack', 'body_font_stack', 'border_radius', 'max_content_width', 'max_story_width' ), 'Story style', $errors );
		}
		if ( isset( $schema['art_direction'] ) && is_array( $schema['art_direction'] ) ) {
			self::validate_scalar_fields( $schema['art_direction'], array( 'treatment', 'visual_language', 'image_direction', 'typography', 'motion_grammar', 'transition_style', 'density' ), 'Story art direction', $errors );
		}
		if ( isset( $schema['source'] ) && is_array( $schema['source'] ) && ! empty( $schema['source']['paragraphs'] ) && is_array( $schema['source']['paragraphs'] ) ) {
			self::validate_item_collection( $schema['source']['paragraphs'], 'Story source paragraphs', $errors );
		}
		if ( isset( $schema['plan']['source_coverage'] ) ) {
			if ( ! is_array( $schema['plan']['source_coverage'] ) ) {
				$errors[] = 'Story plan source_coverage must be an object.';
			} else {
				self::validate_scalar_fields( $schema['plan']['source_coverage'], array( 'paragraphs_received', 'paragraphs_preserved', 'coverage_percent', 'mode' ), 'Story plan source coverage', $errors );
			}
		}
		if ( isset( $schema['plan']['editorial_review'] ) ) {
			// Older saved plans stored the editorial review as a narrative string.
			// New plans use a structured object, but both shapes are safe and renderable.
			if ( ! is_array( $schema['plan']['editorial_review'] ) && ! is_string( $schema['plan']['editorial_review'] ) ) {
				$errors[] = 'Story plan editorial_review must be an object.';
			} elseif ( is_array( $schema['plan']['editorial_review'] ) ) {
				self::validate_scalar_fields( $schema['plan']['editorial_review'], array( 'title', 'summary', 'thesis', 'reader_promise', 'cta_recommendation', 'estimated_words' ), 'Story editorial review', $errors );
			}
		}

		return array(
			'valid'  => empty( $errors ),
			'errors' => $errors,
		);
	}

	public static function is_valid( $schema ) {
		$result = self::validate( $schema );
		return ! empty( $result['valid'] );
	}

	/**
	 * Apply the non-semantic resource limits before any normalization walks an
	 * untrusted provider response. This keeps malformed, deeply nested JSON from
	 * consuming excessive CPU or memory before the full schema validator runs.
	 *
	 * @param mixed $value Decoded provider response.
	 * @return array
	 */
	public static function validate_resource_limits( $value ) {
		if ( ! is_array( $value ) ) {
			return array(
				'valid'  => false,
				'errors' => array( 'Provider response must be a JSON object.' ),
			);
		}
		if ( isset( $value['modules'] ) && is_array( $value['modules'] ) && count( $value['modules'] ) > self::MAX_MODULES ) {
			return array(
				'valid'  => false,
				'errors' => array( 'Provider response contains too many story modules.' ),
			);
		}
		if ( isset( $value['assets'] ) && is_array( $value['assets'] ) && count( $value['assets'] ) > self::MAX_ASSETS ) {
			return array(
				'valid'  => false,
				'errors' => array( 'Provider response contains too many media assets.' ),
			);
		}

		$nodes        = 0;
		$string_bytes = 0;
		$error        = self::tree_error( $value, 0, $nodes, $string_bytes );

		return array(
			'valid'  => '' === $error,
			'errors' => $error ? array( $error ) : array(),
		);
	}

	private static function tree_error( $value, $depth, &$nodes, &$string_bytes ) {
		++$nodes;
		if ( $nodes > self::MAX_TREE_NODES ) {
			return 'Story schema contains too many values.';
		}
		if ( $depth > self::MAX_TREE_DEPTH ) {
			return 'Story schema is nested too deeply.';
		}

		if ( is_array( $value ) ) {
			if ( count( $value ) > self::MAX_COLLECTION_ITEMS ) {
				return 'Story schema contains an oversized collection.';
			}
			foreach ( $value as $item ) {
				$error = self::tree_error( $item, $depth + 1, $nodes, $string_bytes );
				if ( $error ) {
					return $error;
				}
			}
			return '';
		}

		if ( is_string( $value ) ) {
			$length = strlen( $value );
			if ( $length > self::MAX_STRING_BYTES ) {
				return 'Story schema contains an oversized text value.';
			}
			$string_bytes += $length;
			if ( $string_bytes > self::MAX_TOTAL_STRING_BYTES ) {
				return 'Story schema contains too much text.';
			}
			return '';
		}

		return is_scalar( $value ) || null === $value ? '' : 'Story schema contains an unsupported value type.';
	}

	private static function validate_scalar_fields( $object, $fields, $label, &$errors ) {
		foreach ( $fields as $field ) {
			if ( array_key_exists( $field, $object ) && null !== $object[ $field ] && ! is_scalar( $object[ $field ] ) ) {
				$errors[] = $label . ' field ' . $field . ' must be a scalar value.';
			}
		}
	}

	private static function validate_array_fields( $object, $fields, $label, &$errors ) {
		foreach ( $fields as $field ) {
			if ( array_key_exists( $field, $object ) && ! is_array( $object[ $field ] ) ) {
				$errors[] = $label . ' field ' . $field . ' must be an array or object.';
			}
		}
	}

	private static function validate_scalar_list( $items, $label, &$errors ) {
		foreach ( $items as $item ) {
			if ( ! is_scalar( $item ) ) {
				$errors[] = $label . ' may contain only scalar IDs.';
				return;
			}
		}
	}

	private static function validate_item_collection( $items, $label, &$errors ) {
		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) ) {
				$errors[] = $label . ' item ' . $index . ' must be an object.';
				continue;
			}

			self::validate_item_fields( $item, $label . ' item ' . $index, $errors );
		}
	}

	private static function validate_item_fields( $item, $label, &$errors ) {
		self::validate_scalar_fields(
			$item,
			array( 'id', 'title', 'heading', 'label', 'value', 'stat', 'metric', 'number', 'body', 'description', 'details', 'detail', 'explanation', 'summary', 'text', 'source', 'source_context', 'note', 'notes', 'eyebrow', 'date', 'context', 'from', 'to', 'icon', 'type', 'rationale', 'reason', 'why', 'prompt', 'role', 'query' ),
			$label,
			$errors
		);

		foreach ( array( 'relationships', 'relations' ) as $relationship_key ) {
			if ( ! array_key_exists( $relationship_key, $item ) ) {
				continue;
			}
			if ( ! is_array( $item[ $relationship_key ] ) ) {
				$errors[] = $label . ' field ' . $relationship_key . ' must be an array.';
				continue;
			}
			foreach ( $item[ $relationship_key ] as $relation_index => $relationship ) {
				if ( is_array( $relationship ) ) {
					self::validate_scalar_fields( $relationship, array( 'from', 'to', 'label' ), $label . ' relationship ' . $relation_index, $errors );
				} elseif ( ! is_scalar( $relationship ) ) {
					$errors[] = $label . ' relationship ' . $relation_index . ' must be a scalar or object.';
				}
			}
		}
	}

	public static function json_schema() {
		$module_types = self::allowed_modules();

		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'required'             => array( 'version', 'meta', 'plan', 'modules', 'assets', 'style', 'safety' ),
			'properties'           => array(
				'version' => array(
					'type'        => 'string',
					'description' => 'Story schema version.',
				),
				'meta'    => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'properties'           => array(
						'title'          => array( 'type' => 'string' ),
						'slug'           => array( 'type' => 'string' ),
						'summary'        => array( 'type' => 'string' ),
						'reader_promise' => array( 'type' => 'string' ),
					),
				),
				'source'  => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'plan'    => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'art_direction' => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'properties'           => array(
						'treatment'        => array( 'type' => 'string', 'enum' => array( 'systems_explainer', 'editorial_archive', 'cinematic_visual_essay' ) ),
						'visual_language'  => array( 'type' => 'string' ),
						'image_direction'  => array( 'type' => 'string' ),
						'typography'       => array( 'type' => 'string' ),
						'motion_grammar'   => array( 'type' => 'string' ),
						'transition_style' => array( 'type' => 'string' ),
					),
				),
				'modules' => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => true,
						'required'             => array( 'id', 'type', 'source_paragraph_ids', 'approval_status' ),
						'properties'           => array(
							'id'                   => array( 'type' => 'string' ),
							'type'                 => array(
								'type' => 'string',
								'enum' => $module_types,
							),
							'source_paragraph_ids' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'heading'              => array( 'type' => 'string' ),
							'title'                => array( 'type' => 'string' ),
							'body'                 => array( 'type' => 'string' ),
							'eyebrow'              => array( 'type' => 'string' ),
							'subtitle'             => array( 'type' => 'string' ),
							'quote'                => array( 'type' => 'string' ),
							'source'               => array( 'type' => 'string' ),
							'rationale'            => array( 'type' => 'string' ),
							'source_treatment'     => array( 'type' => 'string', 'enum' => array( 'replace', 'complement' ) ),
							'surface_tone'         => array( 'type' => 'string' ),
							'layout_variant'       => array( 'type' => 'string' ),
							'presentation'         => array( 'type' => 'string' ),
							'quote_position'       => array( 'type' => 'string', 'enum' => array( 'left', 'center', 'right' ) ),
							'caption'              => array( 'type' => 'string' ),
							'prompt'               => array( 'type' => 'string' ),
							'notes'                => array( 'type' => 'string' ),
							'button_text'          => array( 'type' => 'string' ),
							'button_url'           => array( 'type' => 'string' ),
							'asset_ids'            => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'steps'                => self::flexible_object_array(),
							'panels'               => self::flexible_object_array(),
							'points'               => self::flexible_object_array(),
							'items'                => self::flexible_object_array(),
							'cards'                => self::flexible_object_array(),
							'nodes'                => self::flexible_object_array(),
							'callouts'             => self::flexible_object_array(),
							'left'                 => self::flexible_object(),
							'right'                => self::flexible_object(),
							'relationships'        => self::flexible_object_array(),
							'mobile'               => self::flexible_object(),
							'motion'               => self::flexible_object(),
							'approval_status'      => array(
								'type' => 'string',
								'enum' => array( 'pending', 'approved', 'rejected', 'draft' ),
							),
						),
					),
				),
				'assets'  => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => true,
						'required'             => array( 'id', 'type', 'status', 'role', 'alt' ),
						'properties'           => array(
							'id'     => array( 'type' => 'string' ),
							'type'   => array( 'type' => 'string' ),
							'status' => array( 'type' => 'string' ),
							'role'   => array( 'type' => 'string' ),
							'alt'    => array( 'type' => 'string' ),
						),
					),
				),
				'style'   => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'safety'  => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
			),
		);
	}

	private static function flexible_object() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
		);
	}

	private static function flexible_object_array() {
		return array(
			'type'  => 'array',
			'items' => self::flexible_object(),
		);
	}
}
