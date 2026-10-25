// The Print and Back buttons of the print pages (invoice, packing slip, thermal receipt, bulk print).
document.addEventListener( 'click', function ( event ) {
	var button = event.target.closest( '[data-stcp-print], [data-stcp-back]' );

	if ( ! button ) {
		return;
	}
	if ( button.hasAttribute( 'data-stcp-print' ) ) {
		window.print();
	} else if ( window.history.length > 1 ) {
		window.history.back();
	} else {
		window.close();
	}
} );
