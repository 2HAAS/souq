/**
 * Souq > Checkout Form builder (markup: Admin::render_checkout_builder()).
 *
 * - WooCommerce field rows are never taken out of the form. Removing one
 *   hides the row, switches on its `souq_checkout_deleted[]` input and shows
 *   its pill in the "Removed WooCommerce fields" tray. The pill brings the
 *   row back exactly as it was.
 * - Custom field rows are deleted outright; new ones come from a <template>.
 * - Rows reorder by dragging the handle, or with the arrow keys on it.
 */
( function () {
	'use strict';

	var form = document.querySelector( '.souq-builder' );
	if ( ! form ) {
		return;
	}

	var i18n = window.souqCheckoutBuilder || {};
	var nextCustom = parseInt( form.getAttribute( 'data-next-custom' ), 10 ) || 1;

	function announce( message ) {
		if ( message && window.wp && window.wp.a11y && window.wp.a11y.speak ) {
			window.wp.a11y.speak( message );
		}
	}

	function format( template, value ) {
		return String( template || '' ).replace( /%[sd]/, value );
	}

	function rowLabel( row ) {
		var input = row.querySelector( '.souq-field-item__label-input' );
		return input && input.value.trim() ? input.value.trim() : row.getAttribute( 'data-field-id' );
	}

	function sectionOf( el ) {
		return el.closest( '.souq-field-section' );
	}

	function pillFor( row ) {
		var section = sectionOf( row );
		var id = row.getAttribute( 'data-field-id' );
		var match = null;
		section.querySelectorAll( '.souq-field-pill' ).forEach( function ( pill ) {
			if ( pill.getAttribute( 'data-field-id' ) === id ) {
				match = pill;
			}
		} );
		return match;
	}

	function rowFor( pill ) {
		var id = pill.getAttribute( 'data-field-id' );
		var match = null;
		sectionOf( pill ).querySelectorAll( '.souq-field-item' ).forEach( function ( row ) {
			if ( row.getAttribute( 'data-field-id' ) === id ) {
				match = row;
			}
		} );
		return match;
	}

	function syncTray( section ) {
		var tray = section.querySelector( '.souq-field-tray' );
		if ( tray ) {
			tray.hidden = ! tray.querySelector( '.souq-field-pill:not([hidden])' );
		}
	}

	/** Save the visual order: 10, 20, 30… for every row in the list. */
	function renumber( list ) {
		list.querySelectorAll( '.souq-field-item' ).forEach( function ( row, index ) {
			var order = row.querySelector( '.souq-field-item__order' );
			if ( order ) {
				order.value = ( index + 1 ) * 10;
			}
		} );
	}

	/* Remove / delete ----------------------------------------------------- */

	function removeRow( row ) {
		var label = rowLabel( row );
		var section = sectionOf( row );

		if ( 'builtin' === row.getAttribute( 'data-kind' ) ) {
			row.hidden = true;
			var flag = row.querySelector( '.souq-field-item__removed' );
			if ( flag ) {
				flag.disabled = false;
			}
			var pill = pillFor( row );
			if ( pill ) {
				pill.querySelector( '.souq-field-pill__label' ).textContent = label;
				pill.hidden = false;
				syncTray( section );
				pill.focus();
			}
			announce( format( i18n.removed, label ) );
			return;
		}

		var next = row.nextElementSibling;
		row.remove();
		var focusTarget = next && next.querySelector( '.souq-field-item__label-input' );
		( focusTarget || section.querySelector( '.souq-field-add' ) ).focus();
	}

	function restoreRow( pill ) {
		var row = rowFor( pill );
		var section = sectionOf( pill );
		if ( ! row ) {
			return;
		}
		pill.hidden = true;
		row.hidden = false;
		var flag = row.querySelector( '.souq-field-item__removed' );
		if ( flag ) {
			flag.disabled = true;
		}
		syncTray( section );

		row.classList.remove( 'souq-field-item--flash' );
		void row.offsetWidth; // Restart the highlight animation.
		row.classList.add( 'souq-field-item--flash' );
		row.scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
		row.querySelector( '.souq-field-item__label-input' ).focus( { preventScroll: true } );
		announce( format( i18n.added, rowLabel( row ) ) );
	}

	/* Add custom field ---------------------------------------------------- */

	function addCustomField( button ) {
		var template = document.getElementById( 'souq-field-row-template' );
		var section = sectionOf( button );
		var list = section.querySelector( '.souq-field-list' );
		if ( ! template || ! list ) {
			return;
		}
		var group = section.getAttribute( 'data-group' );
		var id = 'souq_custom_' + nextCustom++;
		var row = template.content.firstElementChild.cloneNode( true );

		row.setAttribute( 'data-field-id', id );
		row.querySelectorAll( '[name]' ).forEach( function ( input ) {
			input.name = input.name.replace( '[__group__]', '[' + group + ']' ).replace( '[__id__]', '[' + id + ']' );
		} );
		row.querySelector( '.souq-field-item__id' ).textContent = id;
		var handle = row.querySelector( '.souq-field-item__handle' );
		handle.setAttribute( 'aria-label', handle.getAttribute( 'aria-label' ).replace( '__id__', id ) );

		list.appendChild( row );
		renumber( list );
		var label = row.querySelector( '.souq-field-item__label-input' );
		label.focus();
		label.select();
	}

	/* Reorder ------------------------------------------------------------- */

	var drag = null;

	function visibleRows( list ) {
		return Array.prototype.filter.call( list.querySelectorAll( '.souq-field-item' ), function ( row ) {
			return ! row.hidden;
		} );
	}

	form.addEventListener( 'pointerdown', function ( event ) {
		var handle = event.target.closest( '.souq-field-item__handle' );
		if ( ! handle || 0 !== event.button ) {
			return;
		}
		var row = handle.closest( '.souq-field-item' );
		drag = { row: row, list: row.parentNode, moved: false };
		handle.setPointerCapture( event.pointerId );
		row.classList.add( 'souq-field-item--dragging' );
		event.preventDefault();
	} );

	form.addEventListener( 'pointermove', function ( event ) {
		if ( ! drag ) {
			return;
		}
		var rows = visibleRows( drag.list );
		for ( var i = 0; i < rows.length; i++ ) {
			var target = rows[ i ];
			if ( target === drag.row ) {
				continue;
			}
			var rect = target.getBoundingClientRect();
			if ( event.clientY > rect.top && event.clientY < rect.bottom ) {
				var after = event.clientY > rect.top + rect.height / 2;
				drag.list.insertBefore( drag.row, after ? target.nextSibling : target );
				drag.moved = true;
				break;
			}
		}
	} );

	function endDrag() {
		if ( ! drag ) {
			return;
		}
		drag.row.classList.remove( 'souq-field-item--dragging' );
		if ( drag.moved ) {
			renumber( drag.list );
		}
		drag = null;
	}

	form.addEventListener( 'pointerup', endDrag );
	form.addEventListener( 'pointercancel', endDrag );

	form.addEventListener( 'keydown', function ( event ) {
		var handle = event.target.closest( '.souq-field-item__handle' );
		if ( ! handle || ( 'ArrowUp' !== event.key && 'ArrowDown' !== event.key ) ) {
			return;
		}
		event.preventDefault();
		var row = handle.closest( '.souq-field-item' );
		var list = row.parentNode;
		var rows = visibleRows( list );
		var index = rows.indexOf( row );
		var swap = rows[ 'ArrowUp' === event.key ? index - 1 : index + 1 ];
		if ( ! swap ) {
			return;
		}
		list.insertBefore( row, 'ArrowUp' === event.key ? swap : swap.nextSibling );
		renumber( list );
		handle.focus();
		announce( format( i18n.moved, visibleRows( list ).indexOf( row ) + 1 ) );
	} );

	/* Delegated clicks and edits ------------------------------------------ */

	form.addEventListener( 'click', function ( event ) {
		var remove = event.target.closest( '.souq-field-item__delete' );
		if ( remove ) {
			removeRow( remove.closest( '.souq-field-item' ) );
			return;
		}
		var pill = event.target.closest( '.souq-field-pill' );
		if ( pill ) {
			restoreRow( pill );
			return;
		}
		var add = event.target.closest( '.souq-field-add' );
		if ( add ) {
			addCustomField( add );
		}
	} );

	form.addEventListener( 'input', function ( event ) {
		if ( event.target.classList.contains( 'souq-field-item__label-input' ) ) {
			var row = event.target.closest( '.souq-field-item' );
			row.querySelector( '.souq-field-item__name' ).textContent = rowLabel( row );
		}
	} );

	form.addEventListener( 'change', function ( event ) {
		if ( event.target.classList.contains( 'souq-field-item__enabled' ) ) {
			event.target.closest( '.souq-field-item' ).classList.toggle( 'souq-field-item--disabled', ! event.target.checked );
		}
	} );

	/* Keep billing fields same as shipping -------------------------------- */

	var sameToggle = document.getElementById( 'souq-billing-same' );
	var shipping = form.querySelector( '.souq-field-section[data-group="shipping"]' );
	var billing = form.querySelector( '.souq-field-section[data-group="billing"]' );

	if ( ! sameToggle || ! shipping || ! billing ) {
		return;
	}

	var billingBody = billing.querySelector( '.souq-field-section__body' );
	var queued = false;

	/** shipping_city → billing_city, [shipping] → [billing]. Custom IDs stay. */
	function toBilling( text ) {
		return String( text )
			.replace( /\[shipping\]/g, '[billing]' )
			.replace( /(^|\[)shipping_/g, '$1billing_' );
	}

	function retarget( root, source ) {
		root.querySelectorAll( '[data-field-id]' ).forEach( function ( el ) {
			el.setAttribute( 'data-field-id', toBilling( el.getAttribute( 'data-field-id' ) ) );
		} );
		root.querySelectorAll( '[data-group]' ).forEach( function ( el ) {
			el.setAttribute( 'data-group', 'billing' );
		} );
		if ( root.hasAttribute( 'data-group' ) ) {
			root.setAttribute( 'data-group', 'billing' );
		}
		root.querySelectorAll( '[name]' ).forEach( function ( input ) {
			input.name = toBilling( input.name );
		} );
		root.querySelectorAll( '.souq-field-item__removed' ).forEach( function ( input ) {
			input.value = toBilling( input.value );
		} );
		root.querySelectorAll( '.souq-field-item__id' ).forEach( function ( code ) {
			code.textContent = toBilling( code.textContent );
		} );
		root.querySelectorAll( '.souq-field-item--flash, .souq-field-item--dragging' ).forEach( function ( row ) {
			row.classList.remove( 'souq-field-item--flash', 'souq-field-item--dragging' );
		} );
		// cloneNode keeps typed text and ticks but not a select's choice.
		var sourceSelects = source.querySelectorAll( 'select' );
		root.querySelectorAll( 'select' ).forEach( function ( select, index ) {
			if ( sourceSelects[ index ] ) {
				select.value = sourceSelects[ index ].value;
			}
		} );
	}

	/** Replace the billing rows and pills with a copy of the shipping ones. */
	function mirrorShipping() {
		queued = false;
		if ( ! sameToggle.checked ) {
			return;
		}
		[ '.souq-field-list', '.souq-field-tray' ].forEach( function ( selector ) {
			var source = shipping.querySelector( selector );
			var target = billing.querySelector( selector );
			if ( ! source || ! target ) {
				return;
			}
			var copy = source.cloneNode( true );
			retarget( copy, source );
			target.replaceWith( copy );
		} );
	}

	function queueMirror() {
		if ( sameToggle.checked && ! queued ) {
			queued = true;
			window.requestAnimationFrame( mirrorShipping );
		}
	}

	function applySame() {
		var same = sameToggle.checked;
		billing.classList.toggle( 'souq-field-section--mirrored', same );
		if ( billingBody ) {
			billingBody.inert = same;
		}
		if ( same ) {
			mirrorShipping();
		}
		announce( same ? i18n.mirrorOn : i18n.mirrorOff );
	}

	// Typing and ticking fire events; removing, restoring, adding and
	// reordering rows change the DOM.
	shipping.addEventListener( 'input', queueMirror );
	shipping.addEventListener( 'change', queueMirror );
	new MutationObserver( queueMirror ).observe( shipping, {
		subtree: true,
		childList: true,
		attributes: true,
		attributeFilter: [ 'hidden', 'disabled', 'value', 'class' ],
	} );
	sameToggle.addEventListener( 'change', applySame );

	if ( sameToggle.checked ) {
		mirrorShipping();
	}
} )();
