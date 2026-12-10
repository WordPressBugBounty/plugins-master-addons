<?php
/**
 * Tool registry. Tool definitions are built once, stored, and registered as
 * WordPress abilities from that store (design R5, T23): wp_register_ability()
 * takes a materialised schema array, so the cost has to come off the request
 * path by storing the finished arrays. The store is rebuilt when the plugin
 * version, the Elementor version or the provider list changes.
 *
 * Providers are discovered through a filter, never by class name, so the free
 * registry can never fatal on a missing Pro class (T24). Phase 1 ships one
 * provider, Core_Tools, all read-only.
 *
 * In phase 1 abilities are registered only on a request for our MCP route,
 * so other MCP servers on the site cannot see or call them (public abilities
 * are phase 2, E5).
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Builds, stores and registers tool definitions.
 */
final class Tool_Registry {

	const STORE_OPTION = 'jltma_mcp_tool_store';
	const CATEGORY     = 'master-addons';

	/** Keys every definition must have. */
	const REQUIRED = array( 'name', 'label', 'description', 'capability', 'input_schema', 'provider', 'method' );

	/**
	 * Per-request definitions.
	 *
	 * @var array|null
	 */
	private static $definitions = null;

	/**
	 * Provider classes. Each has a static definitions(): array.
	 *
	 * @return string[]
	 */
	public static function providers() {
		/**
		 * Tool providers. Pro adds its own here (T24).
		 *
		 * @param string[] $providers Class names with a static definitions() method.
		 */
		$providers = apply_filters( 'jltma_mcp_tool_providers', array( Core_Tools::class ) );
		$providers = array_values( array_filter( array_unique( (array) $providers ), 'is_string' ) );
		sort( $providers );
		return $providers;
	}

	/**
	 * The store key: everything that would change a schema.
	 *
	 * @return string
	 */
	public static function store_key() {
		$parts = array(
			defined( 'JLTMA_VER' ) ? JLTMA_VER : '0',
			defined( 'JLTMA_PRO_VER' ) ? JLTMA_PRO_VER : '0',
			defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '0',
			implode( ',', self::providers() ),
		);

		/**
		 * Extra inputs to the tool store key. A provider whose definitions can
		 * change without a version bump adds its own version here.
		 *
		 * @param string[] $parts Key parts.
		 */
		$parts = (array) apply_filters( 'jltma_mcp_tool_store_key_parts', $parts );

		return md5( implode( '|', array_map( 'strval', $parts ) ) );
	}

	/**
	 * All definitions, from the store; rebuilt when the key changed.
	 *
	 * @return array[] Keyed by ability name.
	 */
	public static function definitions() {
		if ( null !== self::$definitions ) {
			return self::$definitions;
		}

		$key    = self::store_key();
		$stored = get_option( self::STORE_OPTION );

		if ( is_array( $stored ) && isset( $stored['key'], $stored['tools'] ) && $key === $stored['key'] && is_array( $stored['tools'] ) ) {
			self::$definitions = $stored['tools'];
			return self::$definitions;
		}

		self::$definitions = self::build();
		update_option(
			self::STORE_OPTION,
			array(
				'key'   => $key,
				'built' => time(),
				'tools' => self::$definitions,
			),
			false
		);
		return self::$definitions;
	}

	/**
	 * Builds definitions from every provider. Invalid ones are dropped.
	 *
	 * @return array[]
	 */
	public static function build() {
		$out = array();
		foreach ( self::providers() as $provider ) {
			if ( ! class_exists( $provider ) || ! method_exists( $provider, 'definitions' ) ) {
				continue;
			}
			foreach ( (array) call_user_func( array( $provider, 'definitions' ) ) as $definition ) {
				$definition = self::normalize( $definition, $provider );
				if ( null !== $definition ) {
					$out[ $definition['name'] ] = $definition;
				}
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * A definition built from the providers registered now, by ability name.
	 * Not read from the store. Memoised per request and provider list.
	 *
	 * @param string $name Ability name.
	 * @return array|null
	 */
	public static function live( $name ) {
		static $built = array();
		$key = implode( '|', self::providers() );
		if ( ! isset( $built[ $key ] ) ) {
			$built = array( $key => self::build() );
		}
		return isset( $built[ $key ][ $name ] ) ? $built[ $key ][ $name ] : null;
	}

	/**
	 * Forgets the per-request cache and the store.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$definitions = null;
		delete_option( self::STORE_OPTION );
	}

	/**
	 * Ability names to hand to the server.
	 *
	 * @return string[]
	 */
	public static function ability_names() {
		return array_keys( self::definitions() );
	}

	/**
	 * One definition by ability name or MCP tool name.
	 *
	 * @param string $name Name.
	 * @return array|null
	 */
	public static function get( $name ) {
		$definitions = self::definitions();
		if ( isset( $definitions[ $name ] ) ) {
			return $definitions[ $name ];
		}
		foreach ( $definitions as $definition ) {
			if ( self::tool_name( $definition['name'] ) === $name ) {
				return $definition;
			}
		}
		return null;
	}

	/**
	 * The MCP tool name the adapter derives from an ability name.
	 *
	 * @param string $ability_name Ability name.
	 * @return string
	 */
	public static function tool_name( $ability_name ) {
		return str_replace( '/', '-', $ability_name );
	}

	/**
	 * wp_abilities_api_categories_init.
	 *
	 * @return void
	 */
	public static function register_category() {
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Master Addons', 'master-addons' ),
				'description' => __( 'Read and build this site with Master Addons.', 'master-addons' ),
			)
		);
	}

	/**
	 * wp_abilities_api_init: registers every stored definition.
	 *
	 * @return void
	 */
	public static function register_abilities() {
		foreach ( self::definitions() as $definition ) {
			self::register_one( $definition );
		}
	}

	/**
	 * Registers one definition. Both callbacks go through the pipeline.
	 *
	 * @param array $definition Definition.
	 * @return void
	 */
	private static function register_one( array $definition ) {
		wp_register_ability(
			$definition['name'],
			array(
				'label'               => $definition['label'],
				'description'         => $definition['description'],
				'category'            => self::CATEGORY,
				'input_schema'        => $definition['input_schema'],
				'execute_callback'    => static function ( $input = null ) use ( $definition ) {
					return Pipeline::run( $definition, $input );
				},
				'permission_callback' => static function ( $input = null ) use ( $definition ) {
					return Pipeline::permit( $definition, $input );
				},
				'meta'                => array(
					'show_in_rest' => false,
					'annotations'  => array(
						'readonly'    => $definition['readonly'],
						'destructive' => $definition['destructive'],
						'idempotent'  => $definition['idempotent'],
					),
					'mcp'          => array( 'public' => false ),
				),
			)
		);
	}

	/**
	 * Validates and fills a provider's definition.
	 *
	 * @param mixed  $definition Raw definition.
	 * @param string $provider   Provider class.
	 * @return array|null
	 */
	private static function normalize( $definition, $provider ) {
		if ( ! is_array( $definition ) ) {
			return null;
		}
		$definition['provider'] = isset( $definition['provider'] ) ? $definition['provider'] : $provider;
		foreach ( self::REQUIRED as $key ) {
			if ( empty( $definition[ $key ] ) ) {
				return null;
			}
		}
		if ( ! preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $definition['name'] ) ) {
			return null;
		}
		$definition['readonly']    = ! empty( $definition['readonly'] );
		$definition['destructive'] = ! empty( $definition['destructive'] );
		$definition['idempotent']  = ! empty( $definition['idempotent'] );
		$definition['locked']      = ! empty( $definition['locked'] );
		$definition['group']       = isset( $definition['group'] ) ? (string) $definition['group'] : 'core';
		$definition['tool_name']   = self::tool_name( $definition['name'] );
		return $definition;
	}

	/**
	 * Read-only view for the API endpoints screen: what each tool needs.
	 *
	 * @return array[]
	 */
	public static function catalog() {
		$out = array();
		foreach ( self::definitions() as $definition ) {
			$out[] = array(
				'name'        => $definition['tool_name'],
				'label'       => $definition['label'],
				'description' => $definition['description'],
				'group'       => $definition['group'],
				'capability'  => $definition['capability'],
				'readonly'    => $definition['readonly'],
				'destructive' => $definition['destructive'],
			);
		}
		return $out;
	}
}
