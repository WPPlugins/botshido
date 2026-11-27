<?php
/**
 * Knowledge base reindex queue service.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encapsulates KB reindex queue state and processing.
 */
class NinjaiBot_KB_Reindex_Queue {

	/**
	 * Option key storing queue state.
	 */
	const OPTION_NAME = 'ninjaibot_kb_reindex_queue';

	/**
	 * Cron hook used to process queued jobs.
	 */
	const CRON_HOOK = 'ninjaibot_process_kb_reindex_queue';

	/**
	 * Anti-overlap lock option (autoload no, deleted after each run).
	 */
	const LOCK_OPTION = 'ninjaibot_kb_queue_lock';

	/**
	 * Return the normalized queue state.
	 *
	 * @return array<string, mixed>
	 */
	public function get_state() {
		$state = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}

		$state = wp_parse_args(
			$state,
			array(
				'jobs'           => array(),
				'current_job'    => array(),
				'last_completed' => array(),
				'failed_job'     => array(),
				'retry_count'    => 0,
				'updated_at'     => '',
			)
		);

		$state['jobs']           = is_array( $state['jobs'] ) ? array_values( $state['jobs'] ) : array();
		$state['current_job']    = is_array( $state['current_job'] ) ? $state['current_job'] : array();
		$state['last_completed'] = is_array( $state['last_completed'] ) ? $state['last_completed'] : array();
		$state['failed_job']     = is_array( $state['failed_job'] ) ? $state['failed_job'] : array();
		$state['retry_count']    = isset( $state['retry_count'] ) ? max( 0, absint( $state['retry_count'] ) ) : 0;

		return $state;
	}

	/**
	 * Format a queue scope label.
	 *
	 * @param mixed $scope Queue scope.
	 * @return string
	 */
	public function format_scope_label( $scope ) {
		$scope = sanitize_key( (string) $scope );

		switch ( $scope ) {
			case 'embeddings':
				return __( 'Semantic Embeddings', 'botshido' );
			case 'training':
				return __( 'Training Data', 'botshido' );
			case 'wp_content':
				return __( 'WordPress Content', 'botshido' );
			case 'wp_posts_selection':
				return __( 'Selected Posts', 'botshido' );
			case 'wp_content_cleanup':
				return __( 'WordPress Cleanup', 'botshido' );
			default:
				return __( 'Unknown', 'botshido' );
		}
	}

	/**
	 * Return progress details for a queue job.
	 *
	 * @param mixed $job Queue job.
	 * @return array<string, mixed>
	 */
	public function get_job_progress( $job ) {
		if ( ! is_array( $job ) ) {
			return array(
				'batch_id'   => '',
				'position'   => 0,
				'total'      => 0,
				'percentage' => 0,
				'label'      => '',
			);
		}

		$batch_id   = isset( $job['batch_id'] ) ? sanitize_key( (string) $job['batch_id'] ) : '';
		$position   = isset( $job['batch_position'] ) ? max( 0, absint( $job['batch_position'] ) ) : 0;
		$total      = isset( $job['batch_total'] ) ? max( 0, absint( $job['batch_total'] ) ) : 0;
		$percentage = ( $total > 0 && $position > 0 ) ? min( 100, (int) round( ( $position / $total ) * 100 ) ) : 0;
		$label      = ( $total > 0 && $position > 0 )
			? sprintf( /* translators: 1: current chunk number, 2: total number of chunks. */ __( 'Chunk %1$d of %2$d', 'botshido' ), $position, $total )
			: '';

		return array(
			'batch_id'   => $batch_id,
			'position'   => $position,
			'total'      => $total,
			'percentage' => $percentage,
			'label'      => $label,
		);
	}

	/**
	 * Persist queue state.
	 *
	 * @param array<string, mixed> $state Queue state.
	 * @return void
	 */
	public function update_state( $state ) {
		if ( ! is_array( $state ) ) {
			return;
		}

		$state['updated_at'] = current_time( 'mysql' );
		update_option( self::OPTION_NAME, $state, false );
	}

	/**
	 * Schedule the queue processor if needed.
	 *
	 * @return void
	 */
	public function schedule_processor() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 15, self::CRON_HOOK );
		}
	}

	/**
	 * Build queue jobs for the requested scope.
	 *
	 * @param mixed $scope        Reindex scope.
	 * @param int   $chatbot_id   Chatbot ID.
	 * @param array $post_types   Post types.
	 * @param array $selected_posts Selected posts.
	 * @return array<int, array<string, mixed>>
	 */
	public function build_jobs( $scope, $chatbot_id = 0, $post_types = array(), $selected_posts = array() ) {
		$chatbot_id     = function_exists( 'ninjaibot_get_kb_chatbot_id' ) ? ninjaibot_get_kb_chatbot_id( $chatbot_id ) : absint( $chatbot_id );
		$scope          = sanitize_key( (string) $scope );
		$post_types     = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $post_types ) ) ) );
		$selected_posts = array_values( array_unique( array_filter( array_map( 'intval', (array) $selected_posts ) ) ) );

		if ( empty( $post_types ) ) {
			$post_types = function_exists( 'ninjaibot_get_kb_config_value' )
				? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_post_types', 'ninjaibot_kb_post_types', array( 'page', 'post' ) )
				: (array) get_option( 'ninjaibot_kb_post_types', array( 'page', 'post' ) );
			$post_types = array_values( array_unique( array_filter( array_map( 'sanitize_key', $post_types ) ) ) );
		}

		if ( empty( $post_types ) ) {
			$post_types = array( 'page', 'post' );
		}

		if ( empty( $selected_posts ) && in_array( $scope, array( 'all', 'wp_content' ), true ) ) {
			$selected_posts = function_exists( 'ninjaibot_get_kb_config_value' )
				? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_selected_posts', 'ninjaibot_kb_selected_posts', array() )
				: (array) get_option( 'ninjaibot_kb_selected_posts', array() );
			$selected_posts = array_values( array_unique( array_filter( array_map( 'intval', $selected_posts ) ) ) );
		}

		$base_job = array(
			'chatbot_id'     => $chatbot_id,
			'post_types'     => $post_types,
			'selected_posts' => $selected_posts,
			'queued_at'      => current_time( 'mysql' ),
		);

		if ( 'all' === $scope ) {
			return array_merge(
				array(
					array_merge( $base_job, array( 'scope' => 'training' ) ),
				),
				$this->build_jobs( 'wp_content', $chatbot_id, $post_types, $selected_posts ),
				( class_exists( 'NinjaiBot_Embedding_Service' ) && NinjaiBot_Embedding_Service::is_enabled() ) ? array( array_merge( $base_job, array( 'scope' => 'embeddings', 'after_id' => 0 ) ) ) : array()
			);
		}

		if ( 'training' === $scope ) {
			return array(
				array_merge( $base_job, array( 'scope' => 'training' ) ),
			);
		}

		if ( ! in_array( $scope, array( 'wp_content', 'wp_posts_selection' ), true ) ) {
			return array();
		}

		// The jobs query by type too: without this they would drop selected items of unchecked types.
		$post_types             = ninjaibot_get_kb_selection_post_types( $post_types, $selected_posts );
		$base_job['post_types'] = $post_types;

		$post_ids             = ninjaibot_get_kb_post_ids_for_reindex( $post_types, $selected_posts, $chatbot_id );
		$expected_source_keys = ninjaibot_build_kb_post_source_keys( $post_ids, $chatbot_id );

		if ( empty( $post_ids ) ) {
			return array(
				array_merge(
					$base_job,
					array(
						'scope'                => 'wp_content_cleanup',
						'post_ids'             => array(),
						'cleanup_stale'        => true,
						'expected_source_keys' => array(),
					)
				),
			);
		}

		// With embeddings enabled every chunk of every post costs an HTTP
		// call: shrink the per-job batch so a single cron run stays well
		// inside PHP execution limits.
		$batch_size = ( class_exists( 'NinjaiBot_Embedding_Service' ) && NinjaiBot_Embedding_Service::is_enabled() ) ? 5 : 25;

		$jobs       = array();
		$chunks     = array_chunk( $post_ids, $batch_size );
		$last_index = count( $chunks ) - 1;

		foreach ( $chunks as $index => $chunk_post_ids ) {
			$jobs[] = array_merge(
				$base_job,
				array(
					'scope'                => $scope,
					'post_ids'             => $chunk_post_ids,
					'cleanup_stale'        => $index === $last_index,
					'expected_source_keys' => $index === $last_index ? $expected_source_keys : array(),
				)
			);
		}

		return $jobs;
	}

	/**
	 * Enqueue queue jobs.
	 *
	 * @param array $jobs Queue jobs.
	 * @return bool
	 */
	public function enqueue_jobs( $jobs ) {
		$jobs = is_array( $jobs ) ? array_values( array_filter( $jobs, 'is_array' ) ) : array();
		if ( empty( $jobs ) ) {
			return false;
		}

		$batch_total = count( $jobs );
		$batch_id    = 'kbq_' . wp_generate_password( 12, false, false );

		foreach ( $jobs as $index => $job ) {
			$jobs[ $index ]['batch_id']       = $batch_id;
			$jobs[ $index ]['batch_total']    = $batch_total;
			$jobs[ $index ]['batch_position'] = $index + 1;
		}

		$state                   = $this->get_state();
		$state['jobs']           = array_merge( $state['jobs'], $jobs );
		$state['last_completed'] = array();
		$state['failed_job']     = array();
		$this->update_state( $state );
		$this->schedule_processor();

		return true;
	}

	/**
	 * Retry a failed job.
	 *
	 * @param int $chatbot_id Chatbot ID constraint.
	 * @return bool
	 */
	public function retry_failed_job( $chatbot_id = 0 ) {
		$state      = $this->get_state();
		$failed_job = isset( $state['failed_job']['job'] ) && is_array( $state['failed_job']['job'] ) ? $state['failed_job']['job'] : array();
		if ( empty( $failed_job ) ) {
			return false;
		}

		$chatbot_id        = absint( $chatbot_id );
		$failed_chatbot_id = isset( $failed_job['chatbot_id'] ) ? absint( $failed_job['chatbot_id'] ) : 0;
		if ( $chatbot_id > 0 && $failed_chatbot_id !== $chatbot_id ) {
			return false;
		}

		$retry_count              = isset( $state['failed_job']['retry_count'] ) ? max( 0, absint( $state['failed_job']['retry_count'] ) ) : max( 0, absint( $state['retry_count'] ) );
		$failed_job['retry_count'] = $retry_count + 1;

		$state['jobs']        = array_merge( array( $failed_job ), $state['jobs'] );
		$state['failed_job']  = array();
		$state['current_job'] = array();
		$state['retry_count'] = $failed_job['retry_count'];
		$this->update_state( $state );
		$this->schedule_processor();

		return true;
	}

	/**
	 * Clear a failed job entry.
	 *
	 * @param int $chatbot_id Chatbot ID constraint.
	 * @return bool
	 */
	public function clear_failed_job( $chatbot_id = 0 ) {
		$state      = $this->get_state();
		$failed_job = isset( $state['failed_job']['job'] ) && is_array( $state['failed_job']['job'] ) ? $state['failed_job']['job'] : array();
		if ( empty( $failed_job ) ) {
			return false;
		}

		$chatbot_id        = absint( $chatbot_id );
		$failed_chatbot_id = isset( $failed_job['chatbot_id'] ) ? absint( $failed_job['chatbot_id'] ) : 0;
		if ( $chatbot_id > 0 && $failed_chatbot_id !== $chatbot_id ) {
			return false;
		}

		$state['failed_job']  = array();
		$state['current_job'] = array();
		$state['retry_count'] = 0;
		$this->update_state( $state );

		if ( ! empty( $state['jobs'] ) ) {
			$this->schedule_processor();
		}

		return true;
	}

	/**
	 * Remove queued state related to a deleted chatbot.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return void
	 */
	public function remove_chatbot_jobs( $chatbot_id ) {
		$chatbot_id = absint( $chatbot_id );
		if ( $chatbot_id <= 0 ) {
			return;
		}

		$state = $this->get_state();

		$state['jobs'] = array_values(
			array_filter(
				$state['jobs'],
				static function ( $job ) use ( $chatbot_id ) {
					return ! is_array( $job ) || absint( isset( $job['chatbot_id'] ) ? $job['chatbot_id'] : 0 ) !== $chatbot_id;
				}
			)
		);

		$current_job_chatbot_id = isset( $state['current_job']['chatbot_id'] ) ? absint( $state['current_job']['chatbot_id'] ) : 0;
		if ( $current_job_chatbot_id === $chatbot_id ) {
			$state['current_job'] = array();
		}

		$last_completed_chatbot_id = isset( $state['last_completed']['job']['chatbot_id'] ) ? absint( $state['last_completed']['job']['chatbot_id'] ) : 0;
		if ( $last_completed_chatbot_id === $chatbot_id ) {
			$state['last_completed'] = array();
		}

		$failed_job_chatbot_id = isset( $state['failed_job']['job']['chatbot_id'] ) ? absint( $state['failed_job']['job']['chatbot_id'] ) : 0;
		if ( $failed_job_chatbot_id === $chatbot_id ) {
			$state['failed_job']  = array();
			$state['retry_count'] = 0;
		}

		$this->update_state( $state );

		if ( ! empty( $state['jobs'] ) ) {
			$this->schedule_processor();
			return;
		}

		if ( empty( $state['current_job'] ) && empty( $state['failed_job'] ) ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * Process a single KB reindex job.
	 *
	 * @param mixed $job Queue job.
	 * @return array<string, mixed>
	 */
	public function process_job( $job ) {
		if ( ! is_array( $job ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid reindex job.', 'botshido' ),
			);
		}

		$scope                = isset( $job['scope'] ) ? sanitize_key( (string) $job['scope'] ) : '';
		$chatbot_id           = isset( $job['chatbot_id'] ) ? absint( $job['chatbot_id'] ) : 0;
		$post_types           = isset( $job['post_types'] ) ? array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $job['post_types'] ) ) ) ) : array();
		$post_ids             = isset( $job['post_ids'] ) ? array_values( array_unique( array_filter( array_map( 'intval', (array) $job['post_ids'] ) ) ) ) : array();
		$cleanup_stale        = ! empty( $job['cleanup_stale'] );
		$expected_source_keys = isset( $job['expected_source_keys'] ) ? array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $job['expected_source_keys'] ) ) ) ) : array();

		if ( 'embeddings' === $scope && ! class_exists( 'NinjaiBot_Embedding_Service' ) ) {
			// Free build: a job queued under Pro has nothing to do.
			return array( 'success' => true, 'message' => '' );
		}
		if ( 'embeddings' === $scope ) {
			$result = NinjaiBot_Embedding_Service::reindex_chunk_batch( $chatbot_id, absint( $job['after_id'] ?? 0 ) );
			if ( ! empty( $result['success'] ) && ! empty( $result['next_after_id'] ) ) {
				$next = $job;
				$next['after_id'] = $result['next_after_id'];
				$state = $this->get_state();
				array_unshift( $state['jobs'], $next );
				$this->update_state( $state );
			}
			return $result;
		}

		if ( 'training' === $scope ) {
			$training_data = function_exists( 'ninjaibot_get_kb_config_value' )
				? (string) ninjaibot_get_kb_config_value( $chatbot_id, 'training_data', 'custom_ai_chatbot_training_data', '' )
				: (string) get_option( 'custom_ai_chatbot_training_data', '' );
			ninjaibot_reindex_training_data_kb( $training_data, $chatbot_id );

			return array(
				'success' => true,
				'message' => __( 'Training data re-indexed.', 'botshido' ),
				'scope'   => $scope,
			);
		}

		if ( 'wp_content_cleanup' === $scope ) {
			ninjaibot_cleanup_missing_wp_post_docs( $chatbot_id, $expected_source_keys );

			return array(
				'success' => true,
				'message' => __( 'WordPress content cleanup completed.', 'botshido' ),
				'scope'   => $scope,
			);
		}

		if ( in_array( $scope, array( 'wp_content', 'wp_posts_selection' ), true ) ) {
			if ( empty( $post_types ) ) {
				$post_types = array( 'page', 'post' );
			}

			ninjaibot_sync_wp_posts_to_kb( $post_types, $post_ids, $chatbot_id, $cleanup_stale, $expected_source_keys );

			return array(
				'success' => true,
				'message' => sprintf( /* translators: %d: number of documents. */ __( 'Processed %d WordPress documents.', 'botshido' ), count( $post_ids ) ),
				'scope'   => $scope,
			);
		}

		return array(
			'success' => false,
			'message' => __( 'Unknown reindex job scope.', 'botshido' ),
			'scope'   => $scope,
		);
	}

	/**
	 * Process the queued KB jobs.
	 *
	 * @return void
	 */
	public function process_queue() {
		// Embedding batches still make several HTTP calls per job: give the
		// worker headroom beyond the typical 30s max_execution_time.
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore
			@set_time_limit( 300 );
		}

		// Anti-overlap lock: wp-cron can fire concurrently (system cron plus
		// direct wp-cron.php hits). add_option is atomic — it fails when the
		// row already exists. A lock older than 10 minutes belongs to a dead
		// worker and is reclaimed.
		if ( ! add_option( self::LOCK_OPTION, (string) time(), '', 'no' ) ) {
			$lock_time = (int) get_option( self::LOCK_OPTION, 0 );
			if ( $lock_time > 0 && ( time() - $lock_time ) < 10 * MINUTE_IN_SECONDS ) {
				// Another worker is active: check back shortly.
				if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
					wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_HOOK );
				}
				return;
			}
			delete_option( self::LOCK_OPTION );
			if ( ! add_option( self::LOCK_OPTION, (string) time(), '', 'no' ) ) {
				return;
			}
		}

		try {
			$this->run_queue_step();
		} finally {
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * Run a single queue step (one job) while the lock is held.
	 *
	 * @return void
	 */
	protected function run_queue_step() {
		$state = $this->get_state();

		// A current_job still set here means the previous worker died
		// mid-job (hard timeout, OOM, fatal): surface it as failed so the
		// admin UI shows it and the retry path applies, instead of the
		// queue silently stalling forever.
		if ( ! empty( $state['current_job'] ) ) {
			$dead_job             = $state['current_job'];
			$state['current_job'] = array();
			if ( empty( $state['failed_job'] ) ) {
				$state['failed_job'] = array(
					'job'         => $dead_job,
					'result'      => array(
						'success' => false,
						'message' => __( 'The previous reindex worker was interrupted (timeout or fatal error).', 'botshido' ),
					),
					'failed_at'   => current_time( 'mysql' ),
					'retry_count' => isset( $dead_job['retry_count'] ) ? absint( $dead_job['retry_count'] ) : 0,
				);
			}
			$this->update_state( $state );
			return;
		}

		if ( ! empty( $state['failed_job'] ) ) {
			$state['current_job'] = array();
			$this->update_state( $state );
			return;
		}

		if ( empty( $state['jobs'] ) ) {
			$state['current_job'] = array();
			$this->update_state( $state );
			return;
		}

		$job                  = array_shift( $state['jobs'] );
		$state['current_job'] = $job;
		$this->update_state( $state );

		try {
			$result = $this->process_job( $job );
		} catch ( Throwable $exception ) {
			$result = array(
				'success' => false,
				'message' => $exception->getMessage(),
			);
		}

		$state                = $this->get_state();
		$state['current_job'] = array();

		if ( empty( $result['success'] ) ) {
			$retry_count         = isset( $job['retry_count'] ) ? max( 0, absint( $job['retry_count'] ) ) : 0;
			$state['failed_job'] = array(
				'job'         => $job,
				'result'      => $result,
				'failed_at'   => current_time( 'mysql' ),
				'retry_count' => $retry_count,
			);
			$state['retry_count'] = $retry_count;
			$this->update_state( $state );
			return;
		}

		$state['failed_job']     = array();
		$state['retry_count']    = 0;
		$state['last_completed'] = array(
			'job'         => $job,
			'result'      => $result,
			'finished_at' => current_time( 'mysql' ),
		);
		$this->update_state( $state );

		if ( ! empty( $state['jobs'] ) ) {
			$this->schedule_processor();
		}
	}
}
