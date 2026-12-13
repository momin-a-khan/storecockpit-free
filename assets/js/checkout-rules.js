/*
 * StoreCockpit checkout display rules: shows or hides a checkout box when the customer types in other boxes.
 * The rules come from the page as window.stcpCheckoutRules = { fieldKey: { action, groups: [ [ { field, op, value } ] ] } }.
 * The server decides again when the order is placed, so this only has to make the page feel right.
 */
( function () {
	'use strict';

	var rules = window.stcpCheckoutRules || {};
	var form = null;

	function typed( name ) {
		var box = form.querySelector( '[name="' + name + '"]' );
		var checked;

		if ( ! box ) {
			return '';
		}
		if ( box.type === 'checkbox' ) {
			return box.checked ? box.value : '';
		}
		if ( box.type === 'radio' ) {
			checked = form.querySelector( '[name="' + name + '"]:checked' );
			return checked ? checked.value : '';
		}

		return ( box.value || '' ).trim();
	}

	function met( rule ) {
		var value = typed( rule.field ).toLowerCase();
		var wanted = ( rule.value || '' ).toLowerCase();

		switch ( rule.op ) {
			case 'is':
				return value === wanted;
			case 'not':
				return value !== wanted;
			case 'empty':
				return value === '';
			case 'filled':
				return value !== '';
			case 'contains':
				return wanted !== '' && value.indexOf( wanted ) !== -1;
		}

		return false;
	}

	function shows( block ) {
		var ok = block.groups.some( function ( group ) {
			return group.every( met );
		} );

		return block.action === 'hide' ? ! ok : ok;
	}

	function apply() {
		Object.keys( rules ).forEach( function ( key ) {
			var row = document.getElementById( key + '_field' );
			var show;

			if ( ! row ) {
				return;
			}

			show = shows( rules[ key ] );
			row.hidden = ! show;
			row.style.display = show ? '' : 'none';
		} );
	}

	function start() {
		form = document.querySelector( 'form.checkout' );

		if ( ! form ) {
			return;
		}

		form.addEventListener( 'input', apply );
		form.addEventListener( 'change', apply );

		if ( window.jQuery ) {
			window.jQuery( document.body ).on( 'updated_checkout country_to_state_changed', apply );
		}

		apply();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
