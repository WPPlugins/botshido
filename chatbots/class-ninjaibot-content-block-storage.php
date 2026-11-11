<?php
/**
 * Chatbot-scoped content block storage.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles chatbot-aware content block persistence with legacy fallback.
 */
class NinjaiBot_Content_Block_Storage {

	/**
	 * Chatbot manager.
	 *
	 * @var NinjaiBot_Chatbot_Manager
	 */
	protected $chatbot_manager;

	/**
	 * Constructor.
	 *
	 * @param NinjaiBot_Chatbot_Manager $chatbot_manager Chatbot manager.
	 */
	public function __construct( NinjaiBot_Chatbot_Manager $chatbot_manager ) {
		$this->chatbot_manager = $chatbot_manager;
	}

	/**
	 * Return blocks for one chatbot, with legacy fallback only for the legacy/global scope.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_blocks( $chatbot_id = 0 ) {
		$chatbot_id = (int) $chatbot_id;

		if ( $chatbot_id > 0 ) {
			$chatbot = $this->chatbot_manager->get_chatbot( $chatbot_id );
			if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model ) {
				return array();
			}

			$configuration = $chatbot->get_configuration();
			$blocks        = isset( $configuration['content_blocks'] ) && is_array( $configuration['content_blocks'] )
				? $configuration['content_blocks']
				: array();

			return $this->normalize_blocks( $blocks );
		}

		$blocks = get_option( 'ninjaibot_content_blocks', array() );

		return $this->normalize_blocks( $blocks );
	}

	/**
	 * Return one block by ID.
	 *
	 * @param int    $chatbot_id Chatbot ID.
	 * @param string $block_id   Block ID.
	 * @return array<string, mixed>|null
	 */
	public function get_block( $chatbot_id, $block_id ) {
		$block_id = sanitize_key( (string) $block_id );
		if ( '' === $block_id ) {
			return null;
		}

		foreach ( $this->get_blocks( $chatbot_id ) as $block ) {
			if ( isset( $block['block_id'] ) && $block_id === (string) $block['block_id'] ) {
				return $block;
			}
		}

		return null;
	}

	/**
	 * Save one block for a chatbot.
	 *
	 * @param int                  $chatbot_id   Chatbot ID.
	 * @param array<string, mixed> $block        Block data.
	 * @param string               $old_block_id Previous block ID.
	 * @return bool
	 */
	public function save_block( $chatbot_id, array $block, $old_block_id = '' ) {
		$normalized_block = $this->normalize_block( $block );
		$new_block_id     = isset( $normalized_block['block_id'] ) ? (string) $normalized_block['block_id'] : '';
		$old_block_id     = sanitize_key( (string) $old_block_id );

		if ( '' === $new_block_id ) {
			return false;
		}

		$blocks = array_values(
			array_filter(
				$this->get_blocks( $chatbot_id ),
				static function( $existing_block ) use ( $old_block_id, $new_block_id ) {
					$existing_id = isset( $existing_block['block_id'] ) ? (string) $existing_block['block_id'] : '';
					if ( '' === $existing_id ) {
						return false;
					}

					if ( '' !== $old_block_id && $existing_id === $old_block_id ) {
						return false;
					}

					return $existing_id !== $new_block_id;
				}
			)
		);

		$blocks[] = $normalized_block;
		$blocks   = $this->normalize_blocks( $blocks );

		return $this->persist_blocks( $chatbot_id, $blocks );
	}

	/**
	 * Delete one block for a chatbot.
	 *
	 * @param int    $chatbot_id Chatbot ID.
	 * @param string $block_id   Block ID.
	 * @return bool
	 */
	public function delete_block( $chatbot_id, $block_id ) {
		$block_id = sanitize_key( (string) $block_id );
		if ( '' === $block_id ) {
			return false;
		}

		$blocks = array_values(
			array_filter(
				$this->get_blocks( $chatbot_id ),
				static function( $existing_block ) use ( $block_id ) {
					return ! isset( $existing_block['block_id'] ) || $block_id !== (string) $existing_block['block_id'];
				}
			)
		);

		return $this->persist_blocks( $chatbot_id, $blocks );
	}

	/**
	 * Persist a complete block set.
	 *
	 * @param int   $chatbot_id Chatbot ID.
	 * @param array $blocks     Normalized blocks.
	 * @return bool
	 */
	protected function persist_blocks( $chatbot_id, array $blocks ) {
		$chatbot_id = (int) $chatbot_id;

		if ( $chatbot_id > 0 ) {
			$chatbot = $this->chatbot_manager->get_chatbot( $chatbot_id );
			if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model ) {
				return false;
			}

			$configuration                   = $chatbot->get_configuration();
			$configuration['content_blocks'] = $blocks;

			$updated = $this->chatbot_manager->update_chatbot(
				$chatbot_id,
				array(
					'name'          => $chatbot->get_name(),
					'status'        => $chatbot->get_status(),
					'configuration' => $configuration,
					'api_settings'  => $chatbot->get_api_settings(),
					'ui_settings'   => $chatbot->get_ui_settings(),
				)
			);

			return $updated instanceof NinjaiBot_Chatbot_Model;
		}

		return false !== update_option( 'ninjaibot_content_blocks', $blocks );
	}

	/**
	 * Normalize all blocks and sort by priority.
	 *
	 * @param mixed $blocks Raw blocks.
	 * @return array<int, array<string, mixed>>
	 */
	protected function normalize_blocks( $blocks ) {
		if ( ! is_array( $blocks ) ) {
			return array();
		}

		$normalized = array();
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$normalized_block = $this->normalize_block( $block );
			if ( '' !== $normalized_block['block_id'] ) {
				$normalized[] = $normalized_block;
			}
		}

		usort(
			$normalized,
			static function( $a, $b ) {
				$priority_a = isset( $a['priority'] ) ? (int) $a['priority'] : 100;
				$priority_b = isset( $b['priority'] ) ? (int) $b['priority'] : 100;
				if ( $priority_a === $priority_b ) {
					return 0;
				}
				return ( $priority_a < $priority_b ) ? -1 : 1;
			}
		);

		return array_values( $normalized );
	}

	/**
	 * Normalize a flow_steps array, keeping only valid {field, question} pairs.
	 * Each step may optionally carry:
	 *   - input_type: 'text' (default) | 'buttons'
	 *   - options:    array of button labels (only used when input_type === 'buttons')
	 *
	 * @param mixed $steps Raw steps value.
	 * @return array<int, array<string, mixed>>
	 */
	protected function normalize_flow_steps( $steps ) {
		if ( ! is_array( $steps ) ) {
			return array();
		}
		$normalized = array();
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}
			$field    = isset( $step['field'] )    ? sanitize_key( (string) $step['field'] )                : '';
			$question = isset( $step['question'] ) ? sanitize_textarea_field( (string) $step['question'] )  : '';
			if ( '' === $field || '' === $question ) {
				continue;
			}

			$input_type = ( isset( $step['input_type'] ) && 'buttons' === $step['input_type'] ) ? 'buttons' : 'text';

			$options = array();
			if ( 'buttons' === $input_type && isset( $step['options'] ) && is_array( $step['options'] ) ) {
				foreach ( $step['options'] as $opt ) {
					$opt = sanitize_text_field( (string) $opt );
					if ( '' !== $opt ) {
						$options[] = $opt;
					}
				}
			}

			$step_id  = isset( $step['id'] ) ? sanitize_key( (string) $step['id'] ) : '';
			$next     = isset( $step['next'] ) ? sanitize_key( (string) $step['next'] ) : '';
			$branches = array();

			if ( 'buttons' === $input_type && isset( $step['branches'] ) && is_array( $step['branches'] ) ) {
				foreach ( $step['branches'] as $label => $target ) {
					$label  = sanitize_text_field( (string) $label );
					$target = sanitize_key( (string) $target );
					if ( '' !== $label && '' !== $target ) {
						$branches[ $label ] = $target;
					}
				}
			}

			$normalized_step = array(
				'id'         => '' !== $step_id ? $step_id : 'step_' . count( $normalized ),
				'field'      => $field,
				'question'   => $question,
				'input_type' => $input_type,
				'options'    => $options,
			);

			if ( '' !== $next ) {
				$normalized_step['next'] = $next;
			}
			if ( ! empty( $branches ) ) {
				$normalized_step['branches'] = $branches;
			}

			$normalized[] = $normalized_step;
		}
		return $normalized;
	}

	/**
	 * Normalize one block record.
	 *
	 * @param array<string, mixed> $block Raw block.
	 * @return array<string, mixed>
	 */
	protected function normalize_block( array $block ) {
		$priority = isset( $block['priority'] ) ? (int) $block['priority'] : 100;
		if ( $priority < 1 ) {
			$priority = 1;
		}
		if ( $priority > 9999 ) {
			$priority = 9999;
		}

		$delay_ms = isset( $block['display_delay_ms'] ) ? (int) $block['display_delay_ms'] : 0;
		if ( $delay_ms < 0 ) {
			$delay_ms = 0;
		}
		if ( $delay_ms > 30000 ) {
			$delay_ms = 30000;
		}

		return array(
			'block_id'        => isset( $block['block_id'] ) ? sanitize_key( (string) $block['block_id'] ) : '',
			'enabled'         => ! empty( $block['enabled'] ) ? 1 : 0,
			'priority'        => $priority,
			'content_type'    => isset( $block['content_type'] ) ? sanitize_text_field( (string) $block['content_type'] ) : 'html',
			// content_value stores admin-authored HTML; sanitization happens at render time via wp_kses.
			'content_value'   => isset( $block['content_value'] ) ? (string) $block['content_value'] : '',
			'trigger_type'    => isset( $block['trigger_type'] ) ? sanitize_text_field( (string) $block['trigger_type'] ) : '',
			'trigger_value'   => isset( $block['trigger_value'] ) ? (string) $block['trigger_value'] : '',
			// display_once: if 1, the frontend suppresses re-display within the same session.
			'display_once'    => ! empty( $block['display_once'] ) ? 1 : 0,
			// display_delay_ms: milliseconds to wait before revealing the block (0 = immediate).
			'display_delay_ms'         => $delay_ms,
			// Guided flow fields (only used when content_type === 'flow').
			'flow_intro_message'       => isset( $block['flow_intro_message'] ) ? sanitize_textarea_field( (string) $block['flow_intro_message'] ) : '',
			'flow_steps'               => isset( $block['flow_steps'] ) ? $this->normalize_flow_steps( $block['flow_steps'] ) : array(),
			'flow_completion_message'  => isset( $block['flow_completion_message'] ) ? sanitize_textarea_field( (string) $block['flow_completion_message'] ) : '',
			'flow_completion_email'    => isset( $block['flow_completion_email'] ) ? sanitize_email( (string) $block['flow_completion_email'] ) : '',
		);
	}
}
