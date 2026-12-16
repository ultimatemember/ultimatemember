jQuery( document ).ready( function() {


	/**
	 * Licenses
	 */
	jQuery( document.body ).on( 'click', '.um_license_deactivate', function() {
		jQuery(this).siblings('.um-option-field').val('');
		if ( jQuery(this).siblings('#submit').length ) {
			// clear = true for passing the empty field value to the license form submission
			jQuery(this).siblings('#submit').trigger('click',[ true ]);
		} else {
			jQuery(this).parents('form.um-settings-form').trigger('submit');
		}
	});


	jQuery( document.body ).on( 'click', '.um-settings-form #submit', function( e, clear ) {
		if ( ! clear && '' === jQuery(this).siblings('.um-option-field').val() ) {
			return false;
		}
	});


	/**
	 * Not licenses page
	 */
	if ( jQuery( '#licenses_settings' ).length === 0 ) {
		var changed = false;

		jQuery( 'input, textarea, select' ).on('change', function() {
			changed = true;
		});

		jQuery( '#um-settings-wrap .um-nav-tab-wrapper a, #um-settings-wrap .subsubsub a' ).on( 'click', function() {
			if ( changed ) {
				window.onbeforeunload = function() {
					return wp.i18n.__( 'Are sure, maybe some settings not saved', 'ultimate-member' );
				};
			} else {
				window.onbeforeunload = '';
			}
		});

		jQuery( '.submit input' ).on( 'click', function() {
			window.onbeforeunload = '';
		});
	}


	/**
	 * API key fields ( type = 'api_key' ).
	 *
	 * Markup: a hidden input holds the real value ( the only submitted element ), a single visible
	 * read-only display input shows either the partially-masked value or, once revealed, the full
	 * editable value, and an eye button toggles between the two states.
	 */
	function umApiKeyMask( value, prefix, suffix ) {
		if ( ! value ) {
			return '';
		}
		if ( value.length <= ( prefix + suffix ) ) {
			return new Array( value.length + 1 ).join( '•' );
		}
		var middle = new Array( Math.max( 4, value.length - prefix - suffix ) + 1 ).join( '•' );
		return value.slice( 0, prefix ) + middle + value.slice( value.length - suffix );
	}

	function umApiKeyRefresh( $field ) {
		var value    = $field.find( '.um-api-key-value' ).val();
		var $display = $field.find( '.um-api-key-display' );
		var revealed = $field.hasClass( 'is-revealed' );

		if ( revealed ) {
			$display.val( value ).prop( 'readonly', false );
		} else {
			var prefix = parseInt( $field.data( 'reveal-prefix' ), 10 );
			var suffix = parseInt( $field.data( 'reveal-suffix' ), 10 );
			prefix = isNaN( prefix ) ? 6 : prefix;
			suffix = isNaN( suffix ) ? 4 : suffix;
			$display.val( umApiKeyMask( value, prefix, suffix ) ).prop( 'readonly', true );
		}
	}

	jQuery( '.um-api-key-field' ).each( function() {
		var $field = jQuery( this );
		// Nothing saved yet → start revealed so admins can type a new key immediately.
		if ( '' === $field.find( '.um-api-key-value' ).val() ) {
			$field.addClass( 'is-revealed' );
		}
		umApiKeyRefresh( $field );
	});

	// Keep the hidden value in sync while the display input is editable ( revealed ).
	jQuery( document.body ).on( 'input', '.um-api-key-display', function() {
		var $field = jQuery( this ).closest( '.um-api-key-field' );
		if ( $field.hasClass( 'is-revealed' ) ) {
			$field.find( '.um-api-key-value' ).val( jQuery( this ).val() );
		}
	});

	jQuery( document.body ).on( 'click', '.um-api-key-toggle', function() {
		var $field = jQuery( this ).closest( '.um-api-key-field' );
		var $icon  = jQuery( this ).find( '.dashicons' );

		$field.toggleClass( 'is-revealed' );
		umApiKeyRefresh( $field );

		if ( $field.hasClass( 'is-revealed' ) ) {
			$icon.removeClass( 'dashicons-visibility' ).addClass( 'dashicons-hidden' );
			jQuery( this ).attr({ 'aria-label': wp.i18n.__( 'Hide key', 'ultimate-member' ), title: wp.i18n.__( 'Hide key', 'ultimate-member' ) });
			$field.find( '.um-api-key-display' ).trigger( 'focus' );
		} else {
			$icon.removeClass( 'dashicons-hidden' ).addClass( 'dashicons-visibility' );
			jQuery( this ).attr({ 'aria-label': wp.i18n.__( 'Show key', 'ultimate-member' ), title: wp.i18n.__( 'Show key', 'ultimate-member' ) });
		}
	});


	/**
	 * Settings search.
	 *
	 * The screen only renders the current section, so the search looks through `um_settings_search.index`:
	 * every tab, section, option and email notification ( see Admin_Settings::get_search_index() ).
	 * Opening a result goes to its screen with `#um-setting=<option key>` ( or `#um-section=<title>` ) in the
	 * URL, then the option is scrolled to and highlighted.
	 */
	var umSearchIndex = ( 'undefined' !== typeof um_settings_search && Array.isArray( um_settings_search.index ) ) ? um_settings_search.index : [];
	var umSearchById  = {};
	var umSearchItems = umSearchIndex.map( function( entry, position ) {
		if ( entry.id && ! umSearchById[ entry.id ] ) {
			umSearchById[ entry.id ] = entry;
		}
		return {
			entry:    entry,
			position: position,
			label:    umSearchNormalize( entry.label ),
			path:     umSearchNormalize( ( entry.path || [] ).join( ' ' ) ),
			terms:    umSearchNormalize( entry.terms ),
			desc:     umSearchNormalize( entry.desc ),
			id:       umSearchNormalize( entry.id + ' ' + String( entry.id ).replace( /_/g, ' ' ) )
		};
	});

	var umSearchMaxResults   = 50;
	var umSearchReduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var umSearchFlashTimer;

	/**
	 * Lowercase text without accents, for matching.
	 *
	 * @param {string} text
	 * @returns {string}
	 */
	function umSearchNormalize( text ) {
		text = String( text || '' ).toLowerCase();
		return text.normalize ? text.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ) : text;
	}

	/**
	 * Lowercase text without accents ( as umSearchNormalize() ), with a map from each of its characters to the character of the original
	 * text it comes from ( to highlight the matches in the original text ).
	 *
	 * @param {string} text
	 * @returns {{text: string, map: number[]}}
	 */
	function umSearchFold( text ) {
		var folded = '';
		var map    = [];

		text = String( text || '' );
		for ( var i = 0; i < text.length; i++ ) {
			var part = text.charAt( i ).toLowerCase();
			if ( part.normalize ) {
				part = part.normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' );
			}
			for ( var j = 0; j < part.length; j++ ) {
				folded += part.charAt( j );
				map.push( i );
			}
		}

		return { text: folded, map: map };
	}

	/**
	 * Whether a word of the text starts with the token.
	 *
	 * @param {string} text  Folded text.
	 * @param {string} token Folded token.
	 * @returns {boolean}
	 */
	function umSearchStartsWord( text, token ) {
		var at = text.indexOf( token );
		while ( -1 !== at ) {
			if ( 0 === at || /[^a-z0-9]/.test( text.charAt( at - 1 ) ) ) {
				return true;
			}
			at = text.indexOf( token, at + 1 );
		}
		return false;
	}

	/**
	 * How well an entry matches. Every word of the query must be found in it, the name counts the most.
	 *
	 * @param {Object}   item   Prepared entry.
	 * @param {string[]} tokens Folded words of the query.
	 * @param {string}   phrase Folded query.
	 * @returns {number} 0 when it doesn't match.
	 */
	function umSearchScore( item, tokens, phrase ) {
		var score = 0;

		for ( var i = 0; i < tokens.length; i++ ) {
			var token = tokens[ i ];
			if ( umSearchStartsWord( item.label, token ) ) {
				score += 30;
			} else if ( -1 !== item.label.indexOf( token ) ) {
				score += 20;
			} else if ( -1 !== item.terms.indexOf( token ) ) {
				score += 12;
			} else if ( -1 !== item.path.indexOf( token ) ) {
				score += 10;
			} else if ( -1 !== item.desc.indexOf( token ) ) {
				score += 6;
			} else if ( -1 !== item.id.indexOf( token ) ) {
				score += 4;
			} else {
				return 0;
			}
		}

		if ( item.label === phrase ) {
			score += 100;
		} else if ( 0 === item.label.indexOf( phrase ) ) {
			score += 60;
		} else if ( tokens.length > 1 && -1 !== item.label.indexOf( phrase ) ) {
			score += 40;
		}

		return score;
	}

	/**
	 * Entries that match the query, best first, then in the order of the screens.
	 *
	 * @param {string} query
	 * @returns {Object[]}
	 */
	function umSearchFind( query ) {
		var phrase = umSearchNormalize( query ).replace( /\s+/g, ' ' ).trim();
		var tokens = phrase ? phrase.split( ' ' ) : [];
		var found  = [];

		if ( ! tokens.length ) {
			return found;
		}

		umSearchItems.forEach( function( item ) {
			var score = umSearchScore( item, tokens, phrase );
			if ( score > 0 ) {
				found.push( { item: item, score: score } );
			}
		});

		found.sort( function( a, b ) {
			return ( b.score - a.score ) || ( a.item.position - b.item.position );
		});

		return found.slice( 0, umSearchMaxResults ).map( function( result ) {
			return result.item.entry;
		});
	}

	/**
	 * The text with the words of the query wrapped in <mark>. Built from text nodes, never as HTML.
	 *
	 * @param {string}   text
	 * @param {string[]} tokens Folded words of the query.
	 * @returns {DocumentFragment}
	 */
	function umSearchHighlight( text, tokens ) {
		var fragment = document.createDocumentFragment();
		var folded   = umSearchFold( text );
		var ranges   = [];
		var last     = 0;

		tokens.forEach( function( token ) {
			var at = folded.text.indexOf( token );
			while ( token && -1 !== at ) {
				ranges.push( [ folded.map[ at ], folded.map[ at + token.length - 1 ] + 1 ] );
				at = folded.text.indexOf( token, at + token.length );
			}
		});
		ranges.sort( function( a, b ) {
			return a[0] - b[0];
		});

		ranges.forEach( function( range ) {
			if ( range[1] <= last ) {
				return;
			}
			var start = Math.max( range[0], last );
			if ( start > last ) {
				fragment.appendChild( document.createTextNode( text.slice( last, start ) ) );
			}
			var mark = document.createElement( 'mark' );
			mark.textContent = text.slice( start, range[1] );
			fragment.appendChild( mark );
			last = range[1];
		});

		if ( last < text.length ) {
			fragment.appendChild( document.createTextNode( text.slice( last ) ) );
		}

		return fragment;
	}

	/**
	 * Up to 140 characters of the description, around the first word of the query found in it.
	 *
	 * @param {string}   desc
	 * @param {string[]} tokens Folded words of the query.
	 * @returns {string}
	 */
	function umSearchSnippet( desc, tokens ) {
		var length = 140;
		if ( ! desc || desc.length <= length ) {
			return desc || '';
		}

		var folded = umSearchFold( desc );
		var at     = -1;
		tokens.forEach( function( token ) {
			var found = folded.text.indexOf( token );
			if ( -1 !== found && ( -1 === at || found < at ) ) {
				at = found;
			}
		});

		var start = ( -1 === at ) ? 0 : Math.max( 0, folded.map[ at ] - 40 );
		if ( start + length > desc.length ) {
			start = desc.length - length;
		}

		return ( start > 0 ? '…' : '' ) + desc.slice( start, start + length ).trim() + ( start + length < desc.length ? '…' : '' );
	}

	/**
	 * The settings row ( `.um-forms-line` ) of an option.
	 *
	 * @param {string} id Option key.
	 * @returns {jQuery}
	 */
	function umSearchLine( id ) {
		return jQuery( '#um-settings-form .um-forms-line' ).filter( function() {
			return this.getAttribute( 'data-line_id' ) === id;
		}).first();
	}

	/**
	 * Scroll to an element and highlight it for a moment.
	 *
	 * @param {jQuery}  $element
	 * @param {boolean} focus Whether to move the focus to the first field in it.
	 */
	function umSearchFlash( $element, focus ) {
		var element = $element.get( 0 );

		clearTimeout( umSearchFlashTimer );
		jQuery( '.um-settings-search-target' ).removeClass( 'um-settings-search-target' );

		element.scrollIntoView( { block: 'center', behavior: umSearchReduceMotion ? 'auto' : 'smooth' } );
		void element.offsetWidth; // Restart the animation when the same element is highlighted again.
		$element.addClass( 'um-settings-search-target' );
		umSearchFlashTimer = setTimeout( function() {
			$element.removeClass( 'um-settings-search-target' );
		}, 3000 );

		if ( focus ) {
			var field = $element.find( 'input, select, textarea, button' ).not( '[type="hidden"]' ).filter( ':visible' ).get( 0 );
			if ( field ) {
				field.focus( { preventScroll: true } );
			}
		}
	}

	/**
	 * Go to an option on the current screen.
	 *
	 * An option that is hidden until another option is changed ( `conditional` ) can't be shown, so the
	 * first visible option it depends on is highlighted with a hint instead, until the option shows up.
	 *
	 * @param {string} id Option key.
	 */
	function umSearchGoToSetting( id ) {
		var $line = umSearchLine( id );
		if ( ! $line.length ) {
			return;
		}

		jQuery( document.body ).off( 'change.umSettingsSearch' );
		jQuery( '.um-settings-search-hint' ).remove();

		if ( $line.is( ':visible' ) ) {
			umSearchFlash( $line, true );
			return;
		}

		var entry    = umSearchById[ id ];
		var parentId = entry ? entry.cond : '';
		var $parent  = jQuery();
		for ( var depth = 0; parentId && depth < 10; depth++ ) {
			$parent = umSearchLine( parentId );
			if ( $parent.length && $parent.is( ':visible' ) ) {
				break;
			}
			$parent  = jQuery();
			parentId = umSearchById[ parentId ] ? umSearchById[ parentId ].cond : '';
		}
		if ( ! $parent.length ) {
			return;
		}

		var $hint = jQuery( '<p class="um-settings-search-hint"></p>' ).text(
			/* translators: %s: Name of a setting. */
			wp.i18n.sprintf( wp.i18n.__( '“%s” is shown depending on this setting.', 'ultimate-member' ), entry.label )
		);
		( $parent.is( 'tr' ) ? $parent.children( 'td' ).last() : $parent ).append( $hint );
		umSearchFlash( $parent, true );

		jQuery( document.body ).on( 'change.umSettingsSearch', '.um-forms-field', function() {
			// Let forms.js show or hide the conditional options first.
			setTimeout( function() {
				if ( $line.is( ':visible' ) ) {
					jQuery( document.body ).off( 'change.umSettingsSearch' );
					$hint.remove();
					umSearchFlash( $line, false );
				}
			}, 0 );
		});
	}

	/**
	 * Go to a section heading on the current screen.
	 *
	 * @param {string} title Section title.
	 */
	function umSearchGoToSection( title ) {
		var $heading = jQuery( '#um-settings-wrap h2.title' ).filter( function() {
			return jQuery( this ).text().trim() === title;
		}).first();

		if ( $heading.length ) {
			umSearchFlash( $heading, false );
		}
	}

	/**
	 * Whether a settings URL is the current screen.
	 *
	 * @param {string} url
	 * @returns {boolean}
	 */
	function umSearchIsCurrentScreen( url ) {
		var target, current;
		try {
			target  = new URL( url, window.location.href );
			current = new URL( window.location.href );
		} catch ( e ) {
			return false;
		}

		if ( target.pathname !== current.pathname ) {
			return false;
		}

		return [ 'page', 'tab', 'section', 'email' ].every( function( key ) {
			return ( target.searchParams.get( key ) || '' ) === ( current.searchParams.get( key ) || '' );
		});
	}

	/**
	 * Open a search result.
	 *
	 * @param {Object}  entry  Search entry.
	 * @param {boolean} newTab Whether to open it in a new browser tab.
	 */
	function umSearchOpen( entry, newTab ) {
		var hash = '';
		if ( entry.id && ( 'option' === entry.kind || 'license' === entry.kind ) ) {
			hash = '#um-setting=' + encodeURIComponent( entry.id );
		} else if ( 'section' === entry.kind ) {
			hash = '#um-section=' + encodeURIComponent( entry.label );
		}

		if ( newTab ) {
			window.open( entry.url + hash, '_blank', 'noopener' );
			return;
		}

		if ( umSearchIsCurrentScreen( entry.url ) ) {
			if ( 'option' === entry.kind || 'license' === entry.kind ) {
				umSearchGoToSetting( entry.id );
			} else if ( 'section' === entry.kind ) {
				umSearchGoToSection( entry.label );
			}
			return;
		}

		// Same warning as the tabs links when there are unsaved changes ( see "Not licenses page" above ).
		if ( 'undefined' !== typeof changed && changed ) {
			window.onbeforeunload = function() {
				return wp.i18n.__( 'Are sure, maybe some settings not saved', 'ultimate-member' );
			};
		} else {
			window.onbeforeunload = null;
		}

		window.location.href = entry.url + hash;
	}

	/**
	 * After opening a result on another screen: go to the option or section named in the URL.
	 */
	function umSearchGoToHash() {
		var match = /^#um-(setting|section)=(.+)$/.exec( window.location.hash );
		var value;

		if ( ! match ) {
			return;
		}

		try {
			value = decodeURIComponent( match[2] );
		} catch ( e ) {
			return;
		}

		// So that a reload doesn't jump to it again.
		if ( window.history && window.history.replaceState ) {
			window.history.replaceState( null, '', window.location.pathname + window.location.search );
		}

		// After forms.js has hidden the conditional options.
		setTimeout( function() {
			if ( 'setting' === match[1] ) {
				umSearchGoToSetting( value );
			} else {
				umSearchGoToSection( value );
			}
		}, 0 );
	}

	/**
	 * The search box: results list as you type, keyboard navigation ( ARIA combobox ) and the "/" shortcut.
	 */
	function umSearchInit() {
		var $search = jQuery( '.um-settings-search' );
		if ( ! $search.length || ! umSearchIndex.length ) {
			return;
		}

		var $input    = $search.find( '.um-settings-search-input' );
		var $dropdown = $search.find( '.um-settings-search-dropdown' );
		var $list     = $search.find( '.um-settings-search-results' );
		var $empty    = $search.find( '.um-settings-search-empty' );
		var $status   = $search.find( '.um-settings-search-status' );
		var results   = [];
		var active    = -1;
		var kinds     = {
			tab:     wp.i18n.__( 'Tab', 'ultimate-member' ),
			section: wp.i18n.__( 'Section', 'ultimate-member' ),
			email:   wp.i18n.__( 'Email notification', 'ultimate-member' ),
			license: wp.i18n.__( 'License key', 'ultimate-member' )
		};

		function close() {
			$dropdown.prop( 'hidden', true );
			$input.attr( 'aria-expanded', 'false' ).removeAttr( 'aria-activedescendant' );
			active = -1;
		}

		function setActive( position ) {
			var $options = $list.children();
			$options.removeClass( 'is-active' ).attr( 'aria-selected', 'false' );
			active = position;
			if ( -1 === position ) {
				$input.removeAttr( 'aria-activedescendant' );
				return;
			}
			var $option = $options.eq( position ).addClass( 'is-active' ).attr( 'aria-selected', 'true' );
			$input.attr( 'aria-activedescendant', $option.attr( 'id' ) );
			$option.get( 0 ).scrollIntoView( { block: 'nearest' } );
		}

		function update() {
			var query = $input.val().trim();

			$list.empty();
			active  = -1;
			results = query.length >= 2 ? umSearchFind( query ) : [];

			if ( query.length < 2 ) {
				$status.text( '' );
				close();
				return;
			}

			var tokens = umSearchNormalize( query ).split( /\s+/ ).filter( Boolean );
			results.forEach( function( entry, position ) {
				var $option = jQuery( '<li class="um-settings-search-result" role="option" aria-selected="false"></li>' ).attr( 'id', 'um-settings-search-result-' + position );
				var $title  = jQuery( '<span class="um-settings-search-result-title"></span>' ).append( umSearchHighlight( entry.label, tokens ) );
				if ( kinds[ entry.kind ] ) {
					$title.append( jQuery( '<span class="um-settings-search-result-kind"></span>' ).text( kinds[ entry.kind ] ) );
				}
				$option.append( $title );

				if ( entry.path && entry.path.length ) {
					$option.append( jQuery( '<span class="um-settings-search-result-path"></span>' ).text( entry.path.join( ' › ' ) ) );
				}

				var snippet = umSearchSnippet( entry.desc, tokens );
				if ( snippet ) {
					$option.append( jQuery( '<span class="um-settings-search-result-desc"></span>' ).append( umSearchHighlight( snippet, tokens ) ) );
				}

				$list.append( $option );
			});

			$list.prop( 'hidden', ! results.length );
			/* translators: %s: Search query. */
			$empty.prop( 'hidden', !! results.length ).text( wp.i18n.sprintf( wp.i18n.__( 'No settings found for “%s”.', 'ultimate-member' ), query ) );
			$dropdown.prop( 'hidden', false );
			$input.attr( 'aria-expanded', results.length ? 'true' : 'false' ).removeAttr( 'aria-activedescendant' );
			$list.scrollTop( 0 );

			$status.text(
				results.length ?
					/* translators: %d: Number of settings found. */
					wp.i18n.sprintf( wp.i18n._n( '%d setting found.', '%d settings found.', results.length, 'ultimate-member' ), results.length ) :
					wp.i18n.__( 'No settings found.', 'ultimate-member' )
			);
		}

		$search.prop( 'hidden', false );

		$input.on( 'input', update );

		$input.on( 'focus', function() {
			if ( $dropdown.prop( 'hidden' ) && $input.val().trim().length >= 2 ) {
				update();
			}
		});

		$input.on( 'blur', close );

		$input.on( 'keydown', function( e ) {
			var open = ! $dropdown.prop( 'hidden' );

			switch ( e.key ) {
				case 'ArrowDown':
				case 'ArrowUp':
					e.preventDefault();
					if ( ! open ) {
						update();
					}
					if ( results.length ) {
						var step = 'ArrowDown' === e.key ? 1 : -1;
						setActive( ( active + step + results.length + ( -1 === active && -1 === step ? 1 : 0 ) ) % results.length );
					}
					break;
				case 'Enter':
					e.preventDefault();
					if ( open && results.length ) {
						umSearchOpen( results[ -1 === active ? 0 : active ], e.ctrlKey || e.metaKey );
						if ( ! ( e.ctrlKey || e.metaKey ) ) {
							close();
						}
					}
					break;
				case 'Escape':
					// The first Esc closes the results, the next one clears the box ( browser default ).
					if ( open ) {
						e.preventDefault();
						close();
					}
					break;
			}
		});

		// Keep the focus in the box while clicking a result.
		$dropdown.on( 'mousedown', function( e ) {
			e.preventDefault();
		});

		$list.on( 'mousemove', 'li', function() {
			var position = jQuery( this ).index();
			if ( position !== active ) {
				setActive( position );
			}
		});

		$list.on( 'click', 'li', function( e ) {
			var newTab = e.ctrlKey || e.metaKey || e.shiftKey;
			umSearchOpen( results[ jQuery( this ).index() ], newTab );
			if ( ! newTab ) {
				close();
			}
		});

		// "/" focuses the search, unless typing in a field.
		jQuery( document ).on( 'keydown', function( e ) {
			if ( '/' !== e.key || e.ctrlKey || e.metaKey || e.altKey ) {
				return;
			}
			var target = e.target;
			if ( jQuery( target ).is( 'input, textarea, select, [contenteditable], [contenteditable] *' ) ) {
				return;
			}
			e.preventDefault();
			$input.trigger( 'focus' ).trigger( 'select' );
		});
	}

	umSearchInit();
	umSearchGoToHash();
});
