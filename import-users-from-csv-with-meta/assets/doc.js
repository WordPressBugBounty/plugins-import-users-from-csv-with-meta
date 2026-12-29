jQuery( document ).ready( function( $ ){
	var doc = $( '.acui-doc' );
	var search = $( '#acui-doc-search' );
	var nav = doc.find( '.acui-doc__nav' );

	function normalize( text ){
		text = text.toLowerCase();
		return text.normalize ? text.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ) : text;
	}

	doc.find( '.acui-doc__legacy > tbody > tr' ).each( function( i ){
		var title = $( this ).children( 'th' ).text().trim();

		if( !title )
			return;

		if( !this.id )
			this.id = 'acui-doc-plugin-' + i;

		$( '<li></li>' ).append( $( '<a></a>' ).attr( 'href', '#' + this.id ).text( title ) ).appendTo( nav.find( '[data-group="plugins"] ul' ) );
	} );

	doc.find( '.acui-doc__columns' ).each( function(){
		$( this ).data( 'open', this.open );
	} );

	var links = nav.find( 'a' );
	var blocks = doc.find( '.acui-doc__section, .acui-doc__legacy > tbody > tr' );

	function block_of( link ){
		return $( document.getElementById( link.getAttribute( 'href' ).slice( 1 ) ) );
	}

	function filter(){
		var words = normalize( search.val() ).split( /\s+/ ).filter( Boolean );
		var matches = function( element, extra ){
			var text = normalize( $( element ).text() + ' ' + ( extra || '' ) );
			return words.every( function( word ){ return text.indexOf( word ) !== -1; } );
		};

		blocks.each( function(){
			var block = $( this );
			var title = block.children( 'h4, th' ).text();

			block.prop( 'hidden', !matches( this ) );

			block.find( '.acui-doc__columns' ).each( function(){
				var rows = $( this ).find( 'tbody tr' );
				var group = $( this ).children( 'summary' ).text();
				var found = rows.filter( function(){ return matches( this, title + ' ' + group ); } );

				rows.prop( 'hidden', false );

				if( words.length && found.length )
					rows.not( found ).prop( 'hidden', true );

				$( this ).prop( 'hidden', words.length > 0 && !found.length );
				this.open = words.length > 0 || $( this ).data( 'open' );
			} );

			block.find( 'details' ).not( '.acui-doc__columns' ).each( function(){
				this.open = words.length > 0 && matches( this );
			} );
		} );

		links.each( function(){
			$( this ).parent().prop( 'hidden', block_of( this ).prop( 'hidden' ) );
		} );

		doc.find( '.acui-doc__group' ).each( function(){
			var visible = $( this ).find( blocks ).filter( function(){ return !this.hidden; } ).length > 0;

			$( this ).prop( 'hidden', !visible );
			nav.find( '[data-group="' + $( this ).data( 'group' ) + '"]' ).prop( 'hidden', !visible );
		} );

		doc.find( '.acui-doc__empty' ).prop( 'hidden', blocks.filter( function(){ return !this.hidden; } ).length > 0 );
		mark();
	}

	function mark(){
		var current = null;
		var at_end = window.innerHeight + window.pageYOffset >= document.documentElement.scrollHeight - 4;

		links.each( function(){
			var block = block_of( this );

			if( !block.length || block.prop( 'hidden' ) )
				return;

			if( current === null || at_end || block[0].getBoundingClientRect().top <= 140 )
				current = this;
		} );

		links.removeClass( 'is-current' ).removeAttr( 'aria-current' );
		$( current ).addClass( 'is-current' ).attr( 'aria-current', 'true' );
	}

	search.on( 'input', filter );

	doc.on( 'click', 'a[href^="#"]', function(){
		if( block_of( this ).prop( 'hidden' ) ){
			search.val( '' );
			filter();
		}
	} );

	doc.on( 'click', '.acui-doc__copy', function(){
		var button = $( this );
		var name = button.data( 'name' ) || button.text();
		var done = function(){
			button.data( 'name', name ).addClass( 'is-copied' ).text( acui_doc.copied );
			clearTimeout( button.data( 'timer' ) );
			button.data( 'timer', setTimeout( function(){ button.removeClass( 'is-copied' ).text( name ); }, 1200 ) );
		};
		var fallback = function(){
			var input = $( '<textarea></textarea>' ).css( { position: 'fixed', opacity: 0 } ).val( name ).appendTo( 'body' ).trigger( 'select' );
			var copied = document.execCommand( 'copy' );

			input.remove();
			button.trigger( 'focus' );

			if( copied )
				done();
		};

		if( navigator.clipboard && window.isSecureContext )
			navigator.clipboard.writeText( name ).then( done, fallback );
		else
			fallback();
	} );

	$( '#delete_all_metadata_forcing_password_change' ).on( 'click', function(){
		if( !window.confirm( acui_doc.confirm ) )
			return;

		var button = $( this ).prop( 'disabled', true );
		var result = button.siblings( '.acui-doc__result' ).text( '' );

		$.post( ajaxurl, { action: 'acui_force_reset_password_delete_metas', security: acui_doc.security } ).done( function( response ){
			var rows = String( response ).trim();
			result.text( /^\d+$/.test( rows ) ? acui_doc.done.replace( '%s', rows ) : acui_doc.error );
		} ).fail( function(){
			result.text( acui_doc.error );
		} ).always( function(){
			button.prop( 'disabled', false );
		} );
	} );

	$( window ).on( 'scroll resize', mark );

	if( window.location.hash.length > 1 ){
		var target = document.getElementById( window.location.hash.slice( 1 ) );

		if( target )
			target.scrollIntoView();
	}

	mark();
} );
