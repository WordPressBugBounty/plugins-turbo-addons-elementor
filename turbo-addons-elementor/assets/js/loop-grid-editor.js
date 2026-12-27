/**
 * Turbo Addons — Loop Grid editor.
 *  - "trad-query" control: Select2 that searches posts / terms / authors / templates with AJAX.
 *  - "Create a Template" / "Edit Template" buttons of the Loop Grid widget.
 *  - "Apply & Preview" button of Loop Item templates.
 *  - Re-renders Loop Grids when you come back from editing a template in another tab.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.tradLoopGrid || { editUrl: '', i18n: {} };
	var labelCache = {};

	function ajax( action, data ) {
		return new Promise( function ( resolve, reject ) {
			window.elementorCommon.ajax.addRequest( action, {
				data: data,
				success: resolve,
				error: reject,
			} );
		} );
	}

	function toArray( value ) {
		if ( value === null || value === undefined || value === '' ) {
			return [];
		}
		return ( Array.isArray( value ) ? value : [ value ] ).map( String ).filter( Boolean );
	}

	function notify( message ) {
		try {
			window.elementor.notifications.showToast( { message: message } );
		} catch ( e ) {
			window.alert( message ); // eslint-disable-line no-alert
		}
	}

	$( window ).on( 'elementor:init', function () {
		var Select2 = window.elementor.modules.controls.Select2;

		var QueryControl = Select2.extend( {
			getObject: function () {
				return this.model.get( 'object' ) || 'post';
			},

			settingsModel: function () {
				return ( this.container && this.container.settings ) || ( this.options && this.options.container && this.options.container.settings ) || null;
			},

			sibling: function ( name ) {
				var settings = this.settingsModel();
				return name && settings ? settings.get( name ) : '';
			},

			getSelect2Options: function () {
				var self = this,
					base = Select2.prototype.getSelect2Options.apply( this, arguments );

				return $.extend( base, {
					minimumInputLength: 0,
					language: {
						searching: function () {
							return cfg.i18n.searching || 'Searching…';
						},
						noResults: function () {
							return cfg.i18n.noResults || 'Nothing found';
						},
					},
					ajax: {
						delay: 250,
						transport: function ( params, success, failure ) {
							var data = { object: self.getObject(), q: ( params.data && params.data.term ) || ( params.data && params.data.q ) || '' };
							var postType = self.sibling( self.model.get( 'post_type_control' ) );
							if ( postType && [ 'by_id', 'current_query' ].indexOf( postType ) === -1 ) {
								data.post_type = postType;
							}
							var taxonomy = self.sibling( self.model.get( 'taxonomy_control' ) );
							if ( taxonomy ) {
								data.taxonomy = taxonomy;
							}
							ajax( 'trad_loop_search', data ).then( function ( response ) {
								var cache = labelCache[ self.getObject() ] = labelCache[ self.getObject() ] || {};
								( response.results || [] ).forEach( function ( item ) {
									cache[ item.id ] = item.text;
								} );
								success( response );
							} ).catch( failure );
							return { abort: function () {} };
						},
					},
				} );
			},

			applySavedValue: function () {
				// The <select> only holds options for search results. Add the saved IDs first,
				// otherwise Select2 cannot show them and would clear the value.
				var self = this,
					cache = labelCache[ this.getObject() ] = labelCache[ this.getObject() ] || {};
				if ( this.ui.select && this.ui.select.length ) {
					toArray( this.getControlValue() ).forEach( function ( id ) {
						if ( ! self.ui.select.find( 'option[value="' + id + '"]' ).length ) {
							self.ui.select.append( new Option( cache[ id ] || '#' + id, id, false, false ) );
						}
					} );
				}
				Select2.prototype.applySavedValue.apply( this, arguments );
				this.ensureLabels();
			},

			ensureLabels: function () {
				var self = this,
					object = this.getObject(),
					ids = toArray( this.getControlValue() ),
					cache = labelCache[ object ] = labelCache[ object ] || {},
					missing = ids.filter( function ( id ) {
						return ! cache[ id ];
					} );

				var addOptions = function () {
					var $select = self.ui.select,
						changed = false;
					if ( ! $select || ! $select.length ) {
						return;
					}
					ids.forEach( function ( id ) {
						var $option = $select.find( 'option[value="' + id + '"]' );
						if ( ! cache[ id ] ) {
							return;
						}
						if ( ! $option.length ) {
							$select.append( new Option( cache[ id ], id, true, true ) );
							changed = true;
						} else if ( $option.text() !== cache[ id ] ) {
							// Select2 keeps its own copy of an option's data: replace the option.
							$option.replaceWith( new Option( cache[ id ], id, true, true ) );
							changed = true;
						}
					} );
					if ( changed ) {
						$select.val( self.model.get( 'multiple' ) ? ids : ids[ 0 ] ).trigger( 'change.select2' );
					}
				};

				if ( ! ids.length ) {
					return;
				}
				if ( ! missing.length ) {
					addOptions();
					return;
				}
				ajax( 'trad_loop_labels', { object: object, ids: missing } ).then( function ( labels ) {
					Object.keys( labels || {} ).forEach( function ( id ) {
						cache[ id ] = labels[ id ];
					} );
					addOptions();
				} ).catch( function () {} );
			},
		} );

		window.elementor.addControlView( 'trad-query', QueryControl );

		/* --------------------------------------------------- Buttons */

		var channel = window.elementor.channels.editor;

		var viewContainer = function ( view ) {
			return view.container || ( view.options && view.options.container ) || null;
		};

		channel.on( 'trad:loopGrid:editTemplate', function ( view ) {
			var container = viewContainer( view ),
				id = container && container.settings.get( 'template_id' );
			id = toArray( id )[ 0 ];
			if ( ! id ) {
				notify( cfg.i18n.chooseFirst || 'Choose a template first.' );
				return;
			}
			window.open( cfg.editUrl + id, '_blank' );
		} );

		channel.on( 'trad:loopGrid:createTemplate', function ( view ) {
			var container = viewContainer( view ),
				settings = container && container.settings,
				$button = view.$el.find( 'button' ),
				label = $button.text(),
				tab = window.open( 'about:blank', '_blank' );

			$button.prop( 'disabled', true ).text( cfg.i18n.creating || 'Creating…' );

			ajax( 'trad_loop_create_template', { source: ( settings && settings.get( 'source' ) ) || 'post' } )
				.then( function ( result ) {
					labelCache.template = labelCache.template || {};
					labelCache.template[ String( result.id ) ] = result.title;

					if ( container && window.$e ) {
						window.$e.run( 'document/elements/settings', {
							container: container,
							settings: { template_id: String( result.id ) },
							options: { external: true },
						} );
					} else if ( settings ) {
						settings.set( 'template_id', String( result.id ) );
					}

					if ( tab ) {
						tab.location.href = result.edit_url;
					} else {
						window.open( result.edit_url, '_blank' );
					}
				} )
				.catch( function () {
					if ( tab ) {
						tab.close();
					}
					notify( cfg.i18n.createError || 'The template could not be created.' );
				} )
				.then( function () {
					$button.prop( 'disabled', false ).text( label );
				} );
		} );

		channel.on( 'trad:loopItem:applyPreview', function () {
			var reload = function () {
				// Dynamic tag values are cached in the editor: drop them so the new preview item shows.
				try {
					window.elementor.dynamicTags.cleanCache();
				} catch ( e ) {}
				window.elementor.reloadPreview();
			};
			try {
				var result = window.$e.run( 'document/save/update', { force: true } );
				if ( result && result.then ) {
					result.then( reload );
				} else {
					reload();
				}
			} catch ( e ) {
				reload();
			}
		} );

		/* ------------------------- Refresh after editing in another tab */

		var leftAt = 0;
		$( window ).on( 'blur', function () {
			leftAt = Date.now();
		} ).on( 'focus', function () {
			if ( ! leftAt ) {
				return;
			}
			leftAt = 0;
			var preview = window.elementor.$preview && window.elementor.$preview[ 0 ],
				doc = preview && preview.contentDocument;
			if ( ! doc ) {
				return;
			}
			doc.querySelectorAll( '.elementor-widget-trad-loop-grid[data-id]' ).forEach( function ( el ) {
				try {
					var container = window.elementor.getContainer( el.getAttribute( 'data-id' ) );
					if ( container && container.settings.get( 'template_id' ) ) {
						container.render();
					}
				} catch ( e ) {}
			} );
		} );
	} );
}( jQuery ) );
