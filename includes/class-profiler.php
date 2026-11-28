<?php
/**
 * Development-only request profiler for LightPOS REST endpoints.
 *
 * Enabled only when `define( 'MINIMAL_POS_PROFILE', true );` is set (for example in
 * wp-config.php on a staging site). It adds response headers and an optional log
 * line so the endpoints named in PERFORMANCE-UPGRADE-PLAN.md can be baselined
 * before and after a change. It never alters response bodies.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Measures latency, SQL query count and peak memory per LightPOS REST request.
 */
class Minimal_POS_Profiler {

	/**
	 * Request start (seconds).
	 *
	 * @var float
	 */
	private static float $started_at = 0.0;

	/**
	 * Query counter at request start.
	 *
	 * @var int
	 */
	private static int $queries_at_start = 0;

	/**
	 * Register hooks when profiling is explicitly enabled.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		if ( ! defined( 'MINIMAL_POS_PROFILE' ) || ! MINIMAL_POS_PROFILE ) {
			return;
		}

		add_filter( 'rest_pre_dispatch', [ __CLASS__, 'start' ], 0, 3 );
		add_filter( 'rest_post_dispatch', [ __CLASS__, 'finish' ], PHP_INT_MAX, 3 );
	}

	/**
	 * Start timing a LightPOS REST request.
	 *
	 * @param mixed           $result Pre-dispatch result.
	 * @param WP_REST_Server  $server REST server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function start( $result, $server, $request ) {
		if ( self::is_pos_request( $request ) ) {
			global $wpdb;

			self::$started_at       = microtime( true );
			self::$queries_at_start = isset( $wpdb->num_queries ) ? (int) $wpdb->num_queries : 0;
		}

		return $result;
	}

	/**
	 * Attach measurements to the response.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_REST_Server   $server REST server.
	 * @param WP_REST_Request  $request Request.
	 * @return WP_REST_Response
	 */
	public static function finish( $response, $server, $request ) {
		if ( ! $response instanceof WP_REST_Response || ! self::is_pos_request( $request ) || 0.0 === self::$started_at ) {
			return $response;
		}

		global $wpdb;

		$millis  = ( microtime( true ) - self::$started_at ) * 1000;
		$queries = ( isset( $wpdb->num_queries ) ? (int) $wpdb->num_queries : 0 ) - self::$queries_at_start;
		$peak_mb = memory_get_peak_usage( true ) / MB_IN_BYTES;
		$bytes   = strlen( (string) wp_json_encode( $response->get_data() ) );

		$response->header( 'Server-Timing', sprintf( 'lightpos;dur=%.1f', $millis ) );
		$response->header( 'X-LightPOS-Queries', (string) $queries );
		$response->header( 'X-LightPOS-Peak-Memory-MB', sprintf( '%.1f', $peak_mb ) );
		$response->header( 'X-LightPOS-Payload-Bytes', (string) $bytes );

		/**
		 * Fires with one measurement row per profiled request.
		 *
		 * @param array<string,mixed> $row Measurement.
		 */
		do_action(
			'minimal_pos_profile_row',
			[
				'method'  => $request->get_method(),
				'route'   => $request->get_route(),
				'params'  => $request->get_query_params(),
				'ms'      => round( $millis, 1 ),
				'queries' => $queries,
				'peak_mb' => round( $peak_mb, 1 ),
				'bytes'   => $bytes,
			]
		);

		self::$started_at = 0.0;

		return $response;
	}

	/**
	 * Whether the request targets the LightPOS REST namespace.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function is_pos_request( $request ): bool {
		return $request instanceof WP_REST_Request && 0 === strpos( $request->get_route(), '/minimal-pos/v1/' );
	}
}
