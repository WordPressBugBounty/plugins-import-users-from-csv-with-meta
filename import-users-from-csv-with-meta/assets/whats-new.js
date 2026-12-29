document.addEventListener( 'click', function( event ){
	var button = event.target.closest( '.acui-whats-new .notice-dismiss' );

	if( !button )
		return;

	fetch( window.ajaxurl, {
		method: 'POST',
		credentials: 'same-origin',
		keepalive: true,
		body: new URLSearchParams( { action: 'acui_dismiss_whats_new', security: button.closest( '.acui-whats-new' ).dataset.nonce } )
	} );
} );
