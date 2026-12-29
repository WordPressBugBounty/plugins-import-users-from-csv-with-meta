<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class ACUI_Doc{

	static function get_groups(){
		return array(
			'start' => __( 'Getting started', 'import-users-from-csv-with-meta' ),
			'columns' => __( 'Columns of the file', 'import-users-from-csv-with-meta' ),
			'plugins' => __( 'Your plugins', 'import-users-from-csv-with-meta' ),
			'features' => __( 'Beyond importing', 'import-users-from-csv-with-meta' ),
			'developers' => __( 'For developers', 'import-users-from-csv-with-meta' ),
			'help' => __( 'Help', 'import-users-from-csv-with-meta' ),
		);
	}

	static function get_sections(){
		$sections = array(
			array(
				'id'      => 'example',
				'group'   => 'start',
				'title'   => __( 'Import your users in four steps', 'import-users-from-csv-with-meta' ),
				'content' => self::section_example(),
			),
			array(
				'id'      => 'file',
				'group'   => 'start',
				'title'   => __( 'Prepare your file', 'import-users-from-csv-with-meta' ),
				'content' => self::section_file(),
			),
			array(
				'id'      => 'formats',
				'group'   => 'start',
				'title'   => __( 'File formats', 'import-users-from-csv-with-meta' ),
				'content' => self::section_formats(),
			),
			array(
				'id'      => 'existing',
				'group'   => 'start',
				'title'   => __( 'Users who already exist', 'import-users-from-csv-with-meta' ),
				'content' => self::section_existing(),
			),
			array(
				'id'      => 'columns',
				'group'   => 'columns',
				'title'   => __( 'All the columns you can use', 'import-users-from-csv-with-meta' ),
				'content' => self::section_columns(),
			),
			array(
				'id'      => 'passwords',
				'group'   => 'columns',
				'title'   => __( 'Passwords', 'import-users-from-csv-with-meta' ),
				'content' => self::section_passwords(),
			),
			array(
				'id'      => 'roles',
				'group'   => 'columns',
				'title'   => __( 'Roles', 'import-users-from-csv-with-meta' ),
				'content' => self::section_roles(),
			),
			array(
				'id'      => 'id',
				'group'   => 'columns',
				'title'   => __( 'User ID', 'import-users-from-csv-with-meta' ),
				'content' => self::section_id(),
			),
			array(
				'id'      => 'lists',
				'group'   => 'columns',
				'title'   => __( 'Several values in one cell', 'import-users-from-csv-with-meta' ),
				'content' => self::section_lists(),
			),
			array(
				'id'      => 'manage',
				'group'   => 'features',
				'title'   => __( 'Edit your users in a spreadsheet', 'import-users-from-csv-with-meta' ),
				'content' => self::section_manage(),
			),
			array(
				'id'      => 'export',
				'group'   => 'features',
				'title'   => __( 'Export and move users to another site', 'import-users-from-csv-with-meta' ),
				'content' => self::section_export(),
			),
			array(
				'id'      => 'cron',
				'group'   => 'features',
				'title'   => __( 'Recurring import', 'import-users-from-csv-with-meta' ),
				'content' => self::section_cron(),
			),
			array(
				'id'      => 'force_user_reset_password',
				'group'   => 'features',
				'title'   => __( 'Force users to reset their passwords', 'import-users-from-csv-with-meta' ),
				'content' => self::section_force_reset_password(),
			),
			array(
				'id'      => 'wp_cli',
				'group'   => 'developers',
				'title'   => __( 'WP-CLI (command line)', 'import-users-from-csv-with-meta' ),
				'content' => self::section_wp_cli(),
			),
			array(
				'id'      => 'hooks',
				'group'   => 'developers',
				'title'   => __( 'Hooks', 'import-users-from-csv-with-meta' ),
				'content' => self::section_hooks(),
			),
			array(
				'id'      => 'problems',
				'group'   => 'help',
				'title'   => __( 'Common problems', 'import-users-from-csv-with-meta' ),
				'content' => self::section_problems(),
			),
			array(
				'id'      => 'support',
				'group'   => 'help',
				'title'   => __( 'Any question about it?', 'import-users-from-csv-with-meta' ),
				'content' => self::section_support(),
			),
		);

		$hidden = array();

		if( !ACUI_Manage::current_user_can_manage() )
			$hidden[] = 'manage';

		if( !ACUI_Import::current_user_can_export() )
			$hidden[] = 'export';

		$sections = array_filter( $sections, function( $section ) use ( $hidden ){
			return !in_array( $section['id'], $hidden, true );
		} );

		$sections = apply_filters( 'acui_documentation_sections', array_values( $sections ) );

		if( has_action( 'acui_documentation_after_plugins_activated' ) ){
			ob_start();
			do_action( 'acui_documentation_after_plugins_activated' );
			$legacy_html = trim( ob_get_clean() );

			if( $legacy_html !== '' ){
				$sections[] = array(
					'id'      => '_legacy_addons',
					'group'   => 'plugins',
					'title'   => '',
					'content' => $legacy_html,
				);
			}
		}

		return $sections;
	}

	static function get_section( $id ){
		foreach( self::get_sections() as $section ){
			if( $section['id'] === $id )
				return $section;
		}
		return null;
	}

	static function get_grouped_sections(){
		$grouped = array_fill_keys( array_keys( self::get_groups() ), array() );

		foreach( self::get_sections() as $section ){
			$group = isset( $section['group'] ) && isset( $grouped[ $section['group'] ] ) ? $section['group'] : 'plugins';
			$grouped[ $group ][] = $section;
		}

		return array_filter( $grouped );
	}

	static function enqueue(){
		wp_enqueue_script( 'acui-doc', plugins_url( 'assets/doc.js', dirname( __FILE__ ) ), array( 'jquery' ), filemtime( plugin_dir_path( dirname( __FILE__ ) ) . 'assets/doc.js' ), true );
		wp_localize_script( 'acui-doc', 'acui_doc', array(
			'security' => wp_create_nonce( 'codection-security' ),
			'copied' => __( 'Copied', 'import-users-from-csv-with-meta' ),
			'confirm' => __( 'Are you sure?', 'import-users-from-csv-with-meta' ),
			'error' => __( 'The task could not be done. Reload the page and try again.', 'import-users-from-csv-with-meta' ),
			/* translators: %s: number of users */
			'done' => __( 'Done. Users who no longer have to change their password: %s', 'import-users-from-csv-with-meta' ),
		) );
	}

	static function message(){
		self::enqueue();

		$groups = self::get_groups();
		$grouped = self::get_grouped_sections();
		?>
		<div class="acui-doc">
			<div class="acui-doc__header">
				<h2><?php _e( 'Documentation', 'import-users-from-csv-with-meta' ); ?></h2>
				<p class="acui-doc__search">
					<label class="screen-reader-text" for="acui-doc-search"><?php _e( 'Search in the documentation', 'import-users-from-csv-with-meta' ); ?></label>
					<input type="search" id="acui-doc-search" placeholder="<?php esc_attr_e( 'Search: password, role, billing_phone…', 'import-users-from-csv-with-meta' ); ?>" autocomplete="off">
				</p>
			</div>

			<div class="acui-doc__body">
				<nav class="acui-doc__nav" aria-label="<?php esc_attr_e( 'Documentation', 'import-users-from-csv-with-meta' ); ?>">
					<?php foreach( $grouped as $group => $sections ): ?>
					<div class="acui-doc__nav-group" data-group="<?php echo esc_attr( $group ); ?>">
						<strong><?php echo esc_html( $groups[ $group ] ); ?></strong>
						<ul>
							<?php foreach( $sections as $section ): if( $section['title'] === '' ) continue; ?>
							<li><a href="#<?php echo esc_attr( $section['id'] ); ?>"><?php echo esc_html( wp_strip_all_tags( $section['title'] ) ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					</div>
					<?php endforeach; ?>
				</nav>

				<div class="acui-doc__content">
					<p class="acui-doc__empty" role="status" hidden><?php printf( __( 'Nothing found. Try another word or <a href="%s" target="_blank">ask in the support forum</a>.', 'import-users-from-csv-with-meta' ), 'https://wordpress.org/support/plugin/import-users-from-csv-with-meta/' ); ?></p>
					<?php foreach( $grouped as $group => $sections ): ?>
					<div class="acui-doc__group" data-group="<?php echo esc_attr( $group ); ?>">
						<h3 class="acui-doc__group-title"><?php echo esc_html( $groups[ $group ] ); ?></h3>
						<?php foreach( $sections as $section ): ?>
							<?php if( $section['id'] === '_legacy_addons' ): ?>
							<table class="acui-doc__legacy" role="presentation"><tbody><?php echo $section['content']; ?></tbody></table>
							<?php else: ?>
							<section class="acui-doc__section" id="<?php echo esc_attr( $section['id'] ); ?>">
								<h4><?php echo $section['title']; ?></h4>
								<?php echo $section['content']; ?>
							</section>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}

	static function tab_url( $tab ){
		return esc_url( admin_url( 'tools.php?page=acui&tab=' . $tab ) );
	}

	static function items( $items ){
		return '<ul><li>' . implode( '</li><li>', $items ) . '</li></ul>';
	}

	static function table( $headers, $rows ){
		$html = '<div class="acui-doc__scroll"><table class="widefat striped"><thead><tr>';

		foreach( $headers as $header )
			$html .= '<th scope="col">' . $header . '</th>';

		$html .= '</tr></thead><tbody>';

		foreach( $rows as $row )
			$html .= '<tr><td>' . implode( '</td><td>', $row ) . '</td></tr>';

		return $html . '</tbody></table></div>';
	}

	static function column_name( $name ){
		return '<button type="button" class="acui-doc__copy" title="' . esc_attr__( 'Copy the name of the column', 'import-users-from-csv-with-meta' ) . '">' . esc_html( $name ) . '</button>';
	}

	static function section_example(){
		return '<ol class="acui-doc__steps">'
			. '<li>' . sprintf( __( '<strong>Choose your file</strong> in the <a href="%s">Import</a> tab. Excel (XLSX), CSV, ODS and XML files are accepted.', 'import-users-from-csv-with-meta' ), self::tab_url( 'homepage' ) ) . '</li>'
			. '<li>' . __( '<strong>Match the columns.</strong> The assistant recognises most of them and you choose the rest. You can also clean values and add the same value to every user.', 'import-users-from-csv-with-meta' ) . '</li>'
			. '<li>' . __( '<strong>Choose the options:</strong> the role of new users, what to do with the ones who already exist and if they get an email.', 'import-users-from-csv-with-meta' ) . '</li>'
			. '<li>' . __( '<strong>Check the preview.</strong> It shows who will be created, updated or skipped, and why. Nothing is saved until you start the import.', 'import-users-from-csv-with-meta' ) . '</li>'
			. '</ol>'
			. '<p>' . __( 'No file yet? Download a template with example data, replace the example rows with your users and import it:', 'import-users-from-csv-with-meta' ) . ' ' . ACUI_CSV_Templates::get_links_html() . '</p>';
	}

	static function section_file(){
		$email = sprintf( __( 'required, although you can use <a href="%s">this addon to allow users to be imported without an associated email address</a>.', 'import-users-from-csv-with-meta' ), esc_url( ACUIHelper()->premium_url( 'allow-no-email-addon', 'documentation' ) ) );

		return '<p>' . __( 'One user per row, and the names of the columns in the first row:', 'import-users-from-csv-with-meta' ) . '</p>'
			. self::table(
				array( 'user_login', 'user_email', 'first_name', 'role', 'department' ),
				array(
					array( 'jane.doe', 'jane.doe@example.com', 'Jane', 'subscriber', 'Sales' ),
					array( 'maria.garcia', 'maria.garcia@example.com', 'María', 'editor', 'Marketing' ),
				)
			)
			. self::items( array(
				'<strong>' . __( 'Email:', 'import-users-from-csv-with-meta' ) . '</strong> ' . apply_filters( 'acui_documentation_email_message', $email ),
				'<strong>' . __( 'Username:', 'import-users-from-csv-with-meta' ) . '</strong> ' . __( 'optional. In the assistant you can use the email as username. Empty usernames are generated randomly.', 'import-users-from-csv-with-meta' ),
				'<strong>' . __( 'Any other column', 'import-users-from-csv-with-meta' ) . '</strong> ' . __( 'is saved as a custom field of the user with that name, like "department" in the example.', 'import-users-from-csv-with-meta' ),
			) )
			. '<p class="acui-doc__note">' . __( 'With the import assistant the columns can have any name and order. In the classic screen, the recurring import and the front-end form there is no matching: the first column has to be the username, the second one the email, and the rest need the exact names listed below.', 'import-users-from-csv-with-meta' ) . '</p>';
	}

	static function section_formats(){
		return self::table(
			array( __( 'Format', 'import-users-from-csv-with-meta' ), __( 'Good to know', 'import-users-from-csv-with-meta' ) ),
			array(
				array( '<strong>Excel (XLSX)</strong>', __( 'The first sheet is read, with its dates and leading zeros.', 'import-users-from-csv-with-meta' ) ),
				array( '<strong>CSV</strong>', __( 'Separated by commas, semicolons, tabs or vertical bars: it is detected automatically.', 'import-users-from-csv-with-meta' ) ),
				array( '<strong>ODS</strong>', __( 'The format of LibreOffice and OpenOffice. The first sheet is read.', 'import-users-from-csv-with-meta' ) ),
				array( '<strong>XML</strong>', __( 'The element that repeats is taken as the user, and the elements inside it as the columns.', 'import-users-from-csv-with-meta' ) ),
				array( '<strong>Google Sheets</strong>', __( 'Paste the link of the sheet in the Import tab. It has to be shared with anyone who has the link.', 'import-users-from-csv-with-meta' ) ),
			)
		)
		. '<p>' . __( 'Files in the old XLS format (Excel 2003 and earlier) have to be saved as XLSX first.', 'import-users-from-csv-with-meta' ) . '</p>';
	}

	static function section_existing(){
		return '<p>' . __( 'Users are looked for by ID, then by username and then by email. Existing users are only updated if you choose it in the options of the import, and then:', 'import-users-from-csv-with-meta' ) . '</p>'
			. self::items( array(
				__( 'Only the columns of the file change. Everything else stays as it is.', 'import-users-from-csv-with-meta' ),
				__( 'Emails, roles and passwords have their own options, so they do not change by accident.', 'import-users-from-csv-with-meta' ),
				__( 'Empty cells keep the old value or delete it, as you choose.', 'import-users-from-csv-with-meta' ),
				__( 'The role of administrators is never changed.', 'import-users-from-csv-with-meta' ),
			) );
	}

	static function column_notes(){
		return array(
			'user_login' => __( 'WordPress does not allow changing it later', 'import-users-from-csv-with-meta' ),
			'password' => sprintf( __( 'See <a href="%s">Passwords</a>', 'import-users-from-csv-with-meta' ), '#passwords' ),
			'user_pass' => sprintf( __( 'See <a href="%s">Passwords</a>', 'import-users-from-csv-with-meta' ), '#passwords' ),
			'role' => sprintf( __( 'See <a href="%s">Roles</a>', 'import-users-from-csv-with-meta' ), '#roles' ),
			'id' => sprintf( __( 'See <a href="%s">User ID</a>', 'import-users-from-csv-with-meta' ), '#id' ),
			'user_registered' => '<code>2026-01-31 18:30:00</code>',
			'locale' => '<code>es_ES</code>',
			'user_url' => '<code>https://example.com</code>',
			'billing_country' => '<code>US</code> <code>ES</code>',
			'shipping_country' => '<code>US</code> <code>ES</code>',
			'billing_state' => __( 'The code used by WooCommerce, not the name:', 'import-users-from-csv-with-meta' ) . ' <code>CA</code>',
			'shipping_state' => __( 'The code used by WooCommerce, not the name:', 'import-users-from-csv-with-meta' ) . ' <code>CA</code>',
		);
	}

	static function section_columns(){
		$notes = self::column_notes();
		$html = '<p>' . __( 'These are the columns of this site, including the ones of your plugins. Click a name to copy it.', 'import-users-from-csv-with-meta' ) . '</p>';
		$intro = $html;

		foreach( ACUI_Wizard::get_targets() as $group => $columns ){
			$rows = array();

			foreach( $columns as $key => $label )
				$rows[] = array( self::column_name( $key ), esc_html( wp_strip_all_tags( (string) $label ) ), isset( $notes[ $key ] ) ? $notes[ $key ] : '' );

			$html .= '<details class="acui-doc__columns"' . ( $html === $intro ? ' open' : '' ) . '><summary>' . esc_html( $group ) . ' <span>(' . count( $columns ) . ')</span></summary>'
				. self::table( array( __( 'Column', 'import-users-from-csv-with-meta' ), __( 'Data', 'import-users-from-csv-with-meta' ), __( 'Notes', 'import-users-from-csv-with-meta' ) ), $rows ) . '</details>';
		}

		return $html . '<p>' . sprintf( __( 'Any other name creates or updates a custom field. The ones already used on this site are in <a href="%s">Meta keys</a>.', 'import-users-from-csv-with-meta' ), self::tab_url( 'meta-keys' ) ) . '</p>';
	}

	static function section_id(){
		return '<p>' . __( 'Use a column called <code>id</code> to update users by their WordPress ID:', 'import-users-from-csv-with-meta' ) . '</p>'
			. self::items( array(
				__( '<strong>If the ID exists</strong>, the user is updated, but only when the username of the row is the same. If not, the row is skipped.', 'import-users-from-csv-with-meta' ),
				__( '<strong>If the ID does not exist</strong>, the row fails: WordPress does not allow choosing the ID of a new user.', 'import-users-from-csv-with-meta' ),
			) )
			. '<p>' . __( 'To create new users, leave the cell empty or do not use the column.', 'import-users-from-csv-with-meta' ) . '</p>';
	}

	static function section_passwords(){
		return self::table(
			array( __( 'Column', 'import-users-from-csv-with-meta' ), __( 'What it does', 'import-users-from-csv-with-meta' ) ),
			array(
				array( self::column_name( 'password' ), __( 'The password as the user will write it. If the cell is empty, new users get a random one and existing users keep theirs.', 'import-users-from-csv-with-meta' ) ),
				array( self::column_name( 'user_pass' ), __( 'The encrypted password, as WordPress saves it. It is the way to move users between sites without changing their passwords.', 'import-users-from-csv-with-meta' ) ),
				array( __( 'None of them', 'import-users-from-csv-with-meta' ), __( 'New users get a random password and existing users keep theirs.', 'import-users-from-csv-with-meta' ) ),
			)
		)
		. '<p>' . __( 'Use only one of the two columns. The passwords of existing users only change if you allow it in the options of the import, and your own password is never changed.', 'import-users-from-csv-with-meta' ) . '</p>';
	}

	static function section_roles(){
		$roles = array();

		foreach( ACUI_Helper::get_editable_roles() as $slug => $name )
			$roles[] = array( self::column_name( $slug ), esc_html( $name ) );

		return self::items( array(
				__( '<strong>Without a role column</strong>, new users get the role chosen in the options of the import.', 'import-users-from-csv-with-meta' ),
				__( '<strong>With a column called <code>role</code></strong>, each user gets the role of the row. Rows with an empty role, or with one that does not exist, are skipped.', 'import-users-from-csv-with-meta' ),
				__( '<strong>Several roles:</strong> separate them with commas, for example <code>customer,subscriber</code>.', 'import-users-from-csv-with-meta' ),
				__( '<strong>No role:</strong> write <code>no_role</code>.', 'import-users-from-csv-with-meta' ),
			) )
			. '<p>' . __( 'Write the slug of the role, not its name. These are the ones you can use:', 'import-users-from-csv-with-meta' ) . '</p>'
			. self::table( array( __( 'Slug', 'import-users-from-csv-with-meta' ), __( 'Name', 'import-users-from-csv-with-meta' ) ), $roles );
	}

	static function section_lists(){
		return '<p>' . __( 'Some plugins save several values in the same custom field. You can import them like this:', 'import-users-from-csv-with-meta' ) . '</p>'
			. self::table(
				array( __( 'Type', 'import-users-from-csv-with-meta' ), __( 'How to write it', 'import-users-from-csv-with-meta' ), __( 'Example', 'import-users-from-csv-with-meta' ) ),
				array(
					array( __( 'List', 'import-users-from-csv-with-meta' ), __( 'Separate the values with two colons.', 'import-users-from-csv-with-meta' ), '<code>red::green::blue</code>' ),
					array( __( 'List with keys', 'import-users-from-csv-with-meta' ), __( 'The same, with => between the key and the value.', 'import-users-from-csv-with-meta' ), '<code>size=&gt;L::color=&gt;red</code>' ),
					array( __( 'Serialized data', 'import-users-from-csv-with-meta' ), __( 'Paste the serialized text, as it is in the database.', 'import-users-from-csv-with-meta' ), '<code>a:1:{i:0;s:3:"red";}</code>' ),
				)
			);
	}

	static function section_manage(){
		return '<p>' . sprintf( __( 'In <a href="%s">Manage users</a> you can see and edit your users without any file: names, email, role, addresses and custom fields.', 'import-users-from-csv-with-meta' ), self::tab_url( 'manage' ) ) . '</p>'
			. self::items( array(
				__( 'Edit in the cells, drag to fill, and copy and paste from Excel or Google Sheets.', 'import-users-from-csv-with-meta' ),
				__( 'Filter by role, date, custom field, users without orders or without content, and more.', 'import-users-from-csv-with-meta' ),
				__( 'Select many users to edit, download or delete them at once.', 'import-users-from-csv-with-meta' ),
				__( 'Nothing is saved until you press the button, and you can undo your changes before that.', 'import-users-from-csv-with-meta' ),
			) );
	}

	static function section_export(){
		return '<p>' . sprintf( __( 'In <a href="%s">Export</a> you choose the users, the columns and the format: CSV, Excel (XLSX), ODS or XML.', 'import-users-from-csv-with-meta' ), self::tab_url( 'export' ) ) . '</p>'
			. '<p>' . __( 'To move users to another WordPress with their passwords:', 'import-users-from-csv-with-meta' ) . '</p>'
			. '<ol>'
			. '<li>' . __( 'Install the plugin on both sites.', 'import-users-from-csv-with-meta' ) . '</li>'
			. '<li>' . __( 'In the old site, export with the option to move users to another site.', 'import-users-from-csv-with-meta' ) . '</li>'
			. '<li>' . __( 'In the new site, import that file. The columns are matched automatically.', 'import-users-from-csv-with-meta' ) . '</li>'
			. '</ol>'
			. '<p>' . __( 'That file contains encrypted passwords: delete it when you finish.', 'import-users-from-csv-with-meta' ) . '</p>';
	}

	static function section_force_reset_password(){
		return '<p>' . __( 'With this option, users who get a password in the import have to change it the first time they log in. It works with the profile screen of WordPress and with My account of WooCommerce.', 'import-users-from-csv-with-meta' ) . '</p>'
			. '<p>' . __( 'If another plugin replaces those screens, users could be sent to the profile screen again and again. In that case, turn the option off and remove the obligation from the users who already have it:', 'import-users-from-csv-with-meta' ) . '</p>'
			. '<p><button type="button" id="delete_all_metadata_forcing_password_change" class="button">' . __( 'Stop forcing the password change for all users', 'import-users-from-csv-with-meta' ) . '</button> <span class="acui-doc__result" role="status"></span></p>';
	}

	static function section_cron(){
		$upload_dir = wp_upload_dir();

		return '<p>' . sprintf( __( 'In <a href="%s">Import &gt; Recurring</a> a file is imported automatically as often as you choose. The file can be:', 'import-users-from-csv-with-meta' ), self::tab_url( 'cron' ) ) . '</p>'
			. self::items( array(
				__( '<strong>A URL</strong> to a CSV, XLSX, ODS or XML file. URLs of private or internal networks are not accepted.', 'import-users-from-csv-with-meta' ),
				sprintf( __( '<strong>A file on this server</strong> inside the uploads folder or its subfolders: %s', 'import-users-from-csv-with-meta' ), '<code>' . esc_html( $upload_dir['basedir'] ) . '</code>' ),
			) )
			. '<p>' . __( 'Use the "Check path" button to be sure that the file is accepted before saving.', 'import-users-from-csv-with-meta' ) . '</p>'
			. '<details><summary>' . __( 'For developers: allow another folder', 'import-users-from-csv-with-meta' ) . '</summary>'
			. '<p>' . __( 'If the file has to be in another folder of the server, allow it from a plugin or from the functions.php of your theme. Only add folders you trust:', 'import-users-from-csv-with-meta' ) . '</p>'
			. '<pre>add_filter( \'acui_allowed_local_csv_base_dirs\', function( $dirs ) {' . "\n"
			. '    $dirs[] = \'/home/user/exports\';' . "\n"
			. '    return $dirs;' . "\n"
			. '} );</pre></details>';
	}

	static function section_problems(){
		$problems = array(
			__( 'The preview says that a role does not exist', 'import-users-from-csv-with-meta' ) => sprintf( __( 'Write the slug of the role (shop_manager), not its name (Shop manager). The list is in <a href="%s">Roles</a>.', 'import-users-from-csv-with-meta' ), '#roles' ),
			__( 'Existing users are not updated', 'import-users-from-csv-with-meta' ) => __( 'Choose to update them in the options of the import. Emails, roles and passwords have to be allowed separately, in More options.', 'import-users-from-csv-with-meta' ),
			__( 'Users do not get the email', 'import-users-from-csv-with-meta' ) => sprintf( __( 'Check that the option to send it is on, and its text in <a href="%s">Settings</a>. If other emails of your site do not arrive either, you need an SMTP plugin.', 'import-users-from-csv-with-meta' ), self::tab_url( 'mail-options' ) ),
			__( 'Accents and special characters look wrong', 'import-users-from-csv-with-meta' ) => __( 'Import the file as XLSX, or save it in Excel as "CSV UTF-8".', 'import-users-from-csv-with-meta' ),
			__( 'Phone numbers or postcodes lose their first zeros', 'import-users-from-csv-with-meta' ) => __( 'Excel removes them when it opens a CSV file. Work with an XLSX file and give those columns the Text format.', 'import-users-from-csv-with-meta' ),
			__( 'You need to know what happened in an import', 'import-users-from-csv-with-meta' ) => sprintf( __( 'Look at the <a href="%1$s">log</a> and at the <a href="%2$s">history</a>.', 'import-users-from-csv-with-meta' ), self::tab_url( 'log' ), self::tab_url( 'log-history' ) ),
		);

		$html = '';

		foreach( $problems as $problem => $solution )
			$html .= '<details><summary>' . esc_html( $problem ) . '</summary><p>' . $solution . '</p></details>';

		return $html;
	}

	static function section_wp_cli(){
		$commands = array(
			'wp acui import <file>' => __( 'Imports users from a path or a URL with the same engine as this screen. Options: --role, --update-existing, --update-emails, --update-roles, --update-passwords, --empty-cells, --send-email, --delete-not-present, --change-role-not-present and more.', 'import-users-from-csv-with-meta' ),
			'--auto-map' => __( 'Matches the columns of the file with WordPress fields like the import assistant does, so they can have any name and order. Use --map="Column=field,Other=__skip" to choose some of them by hand.', 'import-users-from-csv-with-meta' ),
			'--dry-run' => __( 'Checks the whole file and shows what would happen with each row, without saving anything.', 'import-users-from-csv-with-meta' ),
			'wp acui export' => __( 'Exports users to a file (--file) or to the standard output, with filters by role, users and registration date, the columns you choose (--columns), delimiter, order and format.', 'import-users-from-csv-with-meta' ),
			'wp acui columns' => __( 'Lists the columns you can use in the file, including the ones added by your plugins and addons.', 'import-users-from-csv-with-meta' ),
			'wp acui history' => __( 'Shows the latest imports and exports, also the ones made from this screen.', 'import-users-from-csv-with-meta' ),
			'wp acui cron run' => __( 'Runs the recurring import of the Cron tab now, in one go. Useful to run it from the crontab of your server instead of WP-Cron.', 'import-users-from-csv-with-meta' ),
		);

		$rows = '';

		foreach( $commands as $command => $description )
			$rows .= '<tr><td><code>' . esc_html( $command ) . '</code></td><td>' . esc_html( $description ) . '</td></tr>';

		return '<p>' . sprintf( __( 'If your server has <a href="%s" target="_blank">WP-CLI</a>, you can import and export users from the command line, with no time limits and from your own scripts and cron jobs:', 'import-users-from-csv-with-meta' ), 'https://wp-cli.org/' ) . '</p>'
			. '<div class="acui-doc__scroll"><table class="widefat striped"><tbody>' . $rows . '</tbody></table></div>'
			. '<p>' . __( 'Examples:', 'import-users-from-csv-with-meta' ) . '</p>'
			. '<pre>wp acui import users.csv --role=subscriber' . "\n"
			. 'wp acui import crm-export.csv --auto-map --dry-run' . "\n"
			. 'wp acui export --role=customer --columns=user_email,first_name,billing_city --file=customers.csv' . "\n"
			. '30 2 * * * cd /var/www/site &amp;&amp; wp acui import /data/users.csv --update-roles=yes</pre>'
			. '<p>' . __( 'The commands run as the user chosen with --user; without it, they use the first administrator. No emails are sent unless you add --send-email. Run <code>wp help acui import</code> or <code>wp help acui export</code> to see every option.', 'import-users-from-csv-with-meta' ) . '</p>';
	}

	static function section_hooks(){
		$url = 'https://codection.com/import-users-csv-meta/listado-de-hooks-de-import-and-exports-users-and-customers/';

		return str_replace( '"' . $url . '"', '"' . esc_url( ACUI_Helper::codection_url( $url, 'doc-hooks' ) ) . '" target="_blank"', __( 'If you are a developer, you can extend or use this plugin with all the hooks we provide, you have <a href="https://codection.com/import-users-csv-meta/listado-de-hooks-de-import-and-exports-users-and-customers/">a list of them here</a>', 'import-users-from-csv-with-meta' ) );
	}

	static function section_support(){
		return self::items( array(
			__( 'Free support (in WordPress forums):', 'import-users-from-csv-with-meta' ) . ' <a href="https://wordpress.org/support/plugin/import-users-from-csv-with-meta/" target="_blank">wordpress.org</a>',
			__( 'Premium support (with a quote):', 'import-users-from-csv-with-meta' ) . ' <a href="mailto:contacto@codection.com">contacto@codection.com</a>',
		) );
	}
}
