( function() {
	'use strict';

	var mode = document.getElementById( 'objectnest-mode' );
	var customFields = document.querySelectorAll( '.objectnest-custom-field' );

	function toggleCustomFields() {
		var visible = mode && 'custom' === mode.value;

		customFields.forEach( function( field ) {
			field.hidden = ! visible;
		} );
	}

	if ( mode ) {
		mode.addEventListener( 'change', toggleCustomFields );
		toggleCustomFields();
	}

	document.querySelectorAll( '[data-objectnest-confirm]' ).forEach( function( button ) {
		button.addEventListener( 'click', function( event ) {
			if ( ! window.confirm( button.getAttribute( 'data-objectnest-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );
}() );
