<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACUI_MCP_Card{
	function __construct(){
		add_action( 'acui_documentation_after_plugins_activated', array( $this, 'documentation' ) );
		add_action( 'acui_help_end', array( $this, 'help' ) );
	}

	static function addon_active(){
		return defined( 'ACUI_MCP_VERSION' );
	}

	static function adapter_active(){
		return is_plugin_active( 'mcp-adapter/mcp-adapter.php' ) && class_exists( '\WP\MCP\Core\McpAdapter' );
	}

	function help(){
		if( self::addon_active() )
			return;
		?>
<div class="postbox">
    <h3 class="hndle"><span>&nbsp;<?php _e( 'Do you use Claude, ChatGPT or other AI assistants?', 'import-users-from-csv-with-meta' ); ?></span></h3>

    <div class="inside" style="display: block;">
        <p><?php printf( __( 'With the <a href="%s" target="_blank">AI Assistants (MCP) addon</a> you can ask them to check a CSV, import users or export the ones you need. Every import is simulated first, and the assistant works with the permissions of your WordPress user, never more.', 'import-users-from-csv-with-meta' ), esc_url( ACUIHelper()->premium_url( 'mcp-addon', 'help-mcp' ) ) ); ?></p>
    </div>
</div>
		<?php
	}

	function documentation(){
		if( self::addon_active() || !self::adapter_active() )
			return;
		?>
		<tr valign="top">
			<th scope="row"><?php _e( 'MCP Adapter is activated', 'import-users-from-csv-with-meta' ); ?></th>
			<td>
				<?php printf( __( 'To let AI assistants (Claude, ChatGPT, Cursor...) check, import and export the users of this site through MCP, with a simulation before every import and without exporting passwords or other secrets, use the <a href="%s" target="_blank">AI Assistants (MCP) addon</a>.', 'import-users-from-csv-with-meta' ), esc_url( ACUIHelper()->premium_url( 'mcp-addon', 'documentation-mcp' ) ) ); ?>
			</td>
		</tr>
		<?php
	}
}

new ACUI_MCP_Card();
