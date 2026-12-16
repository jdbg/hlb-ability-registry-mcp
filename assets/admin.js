/**
 * HLB Ability Registry for MCP — settings screen behavior.
 *
 * Progressive enhancement only: every ability checkbox is rendered visible and
 * enabled server-side, so the page is fully usable with this script disabled.
 * Loaded only on this plugin's own admin pages (see Admin::enqueue_assets()).
 */
( function () {
	'use strict';

	/**
	 * Runs a callback once the DOM is ready.
	 *
	 * @param {Function} fn Callback.
	 */
	function ready( fn ) {
		if ( document.readyState !== 'loading' ) {
			fn();
		} else {
			document.addEventListener( 'DOMContentLoaded', fn );
		}
	}

	/**
	 * Wires up the category tabs.
	 *
	 * @param {HTMLElement} root Settings page root.
	 */
	function initTabs( root ) {
		let tabs = root.querySelectorAll( '.hlb-mcp-tab' );
		if ( ! tabs.length ) {
			return;
		}

		/**
		 * Shows a tab's panel and hides the others.
		 *
		 * @param {HTMLElement} tab   Tab to activate.
		 * @param {boolean}     focus Whether to move focus to the tab.
		 */
		function activate( tab, focus ) {
			tabs.forEach( function ( candidate ) {
				let selected = candidate === tab;
				candidate.classList.toggle( 'nav-tab-active', selected );
				candidate.setAttribute( 'aria-selected', selected ? 'true' : 'false' );
				candidate.setAttribute( 'tabindex', selected ? '0' : '-1' );

				let panel = document.getElementById( candidate.getAttribute( 'aria-controls' ) );
				if ( panel ) {
					panel.hidden = ! selected;
				}
			} );

			if ( focus ) {
				tab.focus();
			}

			if ( window.history && window.history.replaceState ) {
				let url = new URL( window.location.href );
				url.searchParams.set( 'tab', tab.getAttribute( 'data-category' ) );
				window.history.replaceState( null, '', url );
			}
		}

		let params = new URLSearchParams( window.location.search );
		let wanted = params.get( 'tab' );
		let initial = null;

		if ( wanted ) {
			tabs.forEach( function ( candidate ) {
				if ( candidate.getAttribute( 'data-category' ) === wanted ) {
					initial = candidate;
				}
			} );
		}

		activate( initial || tabs[ 0 ], false );

		tabs.forEach( function ( tab, index ) {
			tab.addEventListener( 'click', function () {
				activate( tab, false );
			} );

			tab.addEventListener( 'keydown', function ( event ) {
				let target = null;

				if ( event.key === 'ArrowRight' ) {
					target = tabs[ ( index + 1 ) % tabs.length ];
				} else if ( event.key === 'ArrowLeft' ) {
					target = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
				} else if ( event.key === 'Home' ) {
					target = tabs[ 0 ];
				} else if ( event.key === 'End' ) {
					target = tabs[ tabs.length - 1 ];
				}

				if ( target ) {
					event.preventDefault();
					activate( target, true );
				}
			} );
		} );
	}

	/**
	 * Wires up the ability search box.
	 *
	 * @param {HTMLElement} root Settings page root.
	 */
	function initSearch( root ) {
		let input = root.querySelector( '#hlb-mcp-search-input' );
		let status = root.querySelector( '.hlb-mcp-search-status' );
		let rows = root.querySelectorAll( '.hlb-mcp-row' );
		let tabs = root.querySelectorAll( '.hlb-mcp-tab' );

		if ( ! input || ! rows.length ) {
			return;
		}

		let l10n = window.hlbMcpAdminL10n || {};

		/**
		 * Counts the abilities left visible in a category.
		 *
		 * @param {string} category Category slug.
		 * @return {number} Visible abilities.
		 */
		function visibleCount( category ) {
			let panel = document.getElementById( 'hlb-panel-' + category );
			return panel ? panel.querySelectorAll( '.hlb-mcp-row:not([hidden])' ).length : 0;
		}

		input.addEventListener( 'input', function () {
			let term = input.value.trim().toLowerCase();
			let visible = 0;

			rows.forEach( function ( row ) {
				let haystack = row.getAttribute( 'data-hlb-search' ) || '';
				let match = term === '' || haystack.indexOf( term ) !== -1;
				row.hidden = ! match;
				if ( match ) {
					visible++;
				}
			} );

			tabs.forEach( function ( tab ) {
				let category = tab.getAttribute( 'data-category' );
				let count = visibleCount( category );
				let badge = tab.querySelector( '.hlb-mcp-tab-count' );

				if ( badge ) {
					badge.textContent = String( count );
				}
				tab.classList.toggle( 'hlb-mcp-tab-dimmed', term !== '' && count === 0 );
			} );

			if ( ! status ) {
				return;
			}

			if ( term === '' ) {
				status.textContent = l10n.searchCleared || '';
				return;
			}

			let template = l10n.searchStatus || '%1$d of %2$d abilities match "%3$s".';
			status.textContent = template
				.replace( '%1$d', String( visible ) )
				.replace( '%2$d', String( rows.length ) )
				.replace( '%3$s', term );
		} );
	}

	/**
	 * Enables the per-ability fields only while the override is on.
	 */
	function initOverrideToggle() {
		let toggle = document.getElementById( 'hlb-mcp-override' );
		let fields = document.getElementById( 'hlb-mcp-fields' );

		if ( ! toggle || ! fields ) {
			return;
		}

		/**
		 * Matches the checkbox state to the override toggle.
		 */
		function sync() {
			let boxes = fields.querySelectorAll( 'input[type="checkbox"]' );
			boxes.forEach( function ( box ) {
				box.disabled = ! toggle.checked;
			} );
			fields.style.opacity = toggle.checked ? '1' : '0.55';
		}

		toggle.addEventListener( 'change', sync );
		sync();
	}

	ready( function () {
		document.querySelectorAll( '.hlb-mcp-tabs' ).forEach( function ( root ) {
			initTabs( root );
			initSearch( root );
		} );
		initOverrideToggle();
	} );
} )();
