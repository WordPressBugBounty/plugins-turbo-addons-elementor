/**
 * Turbo Addons — Loop Grid frontend.
 * Masonry layout, "Load more", infinite scroll and AJAX page loading.
 * New pages are fetched as normal pages, so caching plugins and the
 * widget's own query keep working with no extra endpoint.
 */
( function () {
	'use strict';

	var isEditMode = function () {
		return !! ( window.elementorFrontend && window.elementorFrontend.isEditMode && window.elementorFrontend.isEditMode() );
	};

	function runElementorHandlers( nodes ) {
		if ( ! window.elementorFrontend || ! window.elementorFrontend.elementsHandler || ! window.jQuery ) {
			return;
		}
		nodes.forEach( function ( node ) {
			node.querySelectorAll( '.elementor-element' ).forEach( function ( el ) {
				try {
					window.elementorFrontend.elementsHandler.runReadyTrigger( window.jQuery( el ) );
				} catch ( e ) {}
			} );
		} );
	}

	function LoopGrid( root, widget ) {
		this.root = root;
		this.widget = widget;
		this.itemsEl = root.querySelector( '.trad-loop-grid__items' );
		this.loading = false;
		try {
			this.settings = JSON.parse( root.getAttribute( 'data-trad-loop' ) || '{}' );
		} catch ( e ) {
			this.settings = {};
		}
		if ( ! this.itemsEl ) {
			return;
		}
		this.initMasonry();
		this.initPagination();
	}

	/* ---------------------------------------------------------- Masonry */

	LoopGrid.prototype.initMasonry = function () {
		var self = this;
		if ( ! this.settings.masonry ) {
			return;
		}
		this.layoutQueued = false;
		this.layout();

		if ( window.ResizeObserver ) {
			this.observer = new ResizeObserver( function () {
				self.queueLayout();
			} );
			this.observeItems( this.itemsEl.children );
		}
		window.addEventListener( 'resize', function () {
			self.queueLayout();
		} );
		this.itemsEl.addEventListener( 'load', function () {
			self.queueLayout();
		}, true );
	};

	LoopGrid.prototype.observeItems = function ( items ) {
		var self = this;
		if ( ! this.observer ) {
			return;
		}
		Array.prototype.forEach.call( items, function ( item ) {
			var inner = item.querySelector( ':scope > .elementor' ) || item;
			self.observer.observe( inner );
		} );
	};

	LoopGrid.prototype.queueLayout = function () {
		var self = this;
		if ( this.layoutQueued ) {
			return;
		}
		this.layoutQueued = true;
		window.requestAnimationFrame( function () {
			self.layoutQueued = false;
			self.layout();
		} );
	};

	LoopGrid.prototype.layout = function () {
		var root = this.root,
			items = this.itemsEl.children,
			columns = parseInt( window.getComputedStyle( root ).getPropertyValue( '--trad-lg-columns' ), 10 ) || 1;

		// Read the real row gap (any unit) before switching to 1px rows.
		root.classList.remove( 'trad-loop-grid--masonry-ready' );
		var gap = parseFloat( window.getComputedStyle( this.itemsEl ).rowGap ) || 0;

		if ( columns < 2 ) {
			Array.prototype.forEach.call( items, function ( item ) {
				item.style.gridRowEnd = '';
			} );
			return;
		}

		var heights = Array.prototype.map.call( items, function ( item ) {
			var inner = item.querySelector( ':scope > .elementor' ) || item;
			return inner.getBoundingClientRect().height;
		} );

		root.classList.add( 'trad-loop-grid--masonry-ready' );
		Array.prototype.forEach.call( items, function ( item, i ) {
			item.style.gridRowEnd = 'span ' + Math.max( 1, Math.ceil( heights[ i ] + gap ) );
		} );
	};

	/* ------------------------------------------------------- Pagination */

	LoopGrid.prototype.initPagination = function () {
		var self = this,
			type = this.settings.pagination;

		if ( ! type ) {
			return;
		}

		this.root.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( 'a' );
			if ( ! link || ! self.root.contains( link ) ) {
				return;
			}
			var isLoadMore = link.classList.contains( 'trad-loop-grid__load-more' );
			var isPageLink = !! link.closest( '.trad-loop-grid__pagination' );

			if ( isEditMode() && ( isLoadMore || isPageLink ) ) {
				event.preventDefault();
				return;
			}
			if ( isLoadMore ) {
				event.preventDefault();
				self.loadMore();
			} else if ( isPageLink && 'ajax' === self.settings.loadType ) {
				event.preventDefault();
				self.loadPage( link.href );
			}
		} );

		if ( 'load_more_infinite_scroll' === type && ! isEditMode() ) {
			this.initInfinite();
		}
	};

	LoopGrid.prototype.fetchWidget = function ( url ) {
		var self = this;
		return window.fetch( url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'TradLoopGrid' } } )
			.then( function ( response ) {
				// A failed request must not look like "no more posts".
				if ( ! response.ok ) {
					throw new Error( 'HTTP ' + response.status );
				}
				return response.text();
			} )
			.then( function ( html ) {
				var doc = new window.DOMParser().parseFromString( html, 'text/html' ),
					id = self.widget && self.widget.getAttribute( 'data-id' ),
					scope = id ? doc.querySelector( '.elementor-element-' + id + ' .trad-loop-grid' ) : null;
				return scope || doc.querySelector( '.trad-loop-grid' );
			} );
	};

	LoopGrid.prototype.adopt = function ( nodes ) {
		var self = this,
			added = [];
		nodes.forEach( function ( node ) {
			var imported = document.importNode( node, true );
			self.itemsEl.appendChild( imported );
			added.push( imported );
		} );
		return added;
	};

	LoopGrid.prototype.afterInsert = function ( added ) {
		runElementorHandlers( added );
		if ( this.settings.masonry ) {
			this.observeItems( added );
			this.layout();
		}
	};

	LoopGrid.prototype.setLoading = function ( on, paging ) {
		this.loading = on;
		this.root.classList.toggle( 'is-loading', on );
		this.root.classList.toggle( 'is-paging', !! ( on && paging ) );
	};

	LoopGrid.prototype.loadMore = function () {
		var self = this,
			button = this.root.querySelector( '.trad-loop-grid__load-more' ),
			next = button && button.getAttribute( 'data-next' );

		if ( this.loading || ! next ) {
			return;
		}
		this.setLoading( true );

		this.fetchWidget( next )
			.then( function ( remote ) {
				var nodes = remote ? Array.prototype.slice.call( remote.querySelectorAll( '.trad-loop-grid__items > .trad-loop-grid__item' ) ) : [];
				var added = self.adopt( nodes );
				var remoteButton = remote ? remote.querySelector( '.trad-loop-grid__load-more' ) : null;

				if ( remoteButton && nodes.length ) {
					button.setAttribute( 'data-next', remoteButton.getAttribute( 'data-next' ) );
					button.setAttribute( 'href', remoteButton.getAttribute( 'data-next' ) );
				} else {
					self.finish();
				}
				self.setLoading( false );
				self.afterInsert( added );
				self.recheckInfinite();
			} )
			.catch( function () {
				self.setLoading( false );
			} );
	};

	LoopGrid.prototype.finish = function () {
		var button = this.root.querySelector( '.trad-loop-grid__load-more' ),
			message = this.root.querySelector( '.trad-loop-grid__no-more' );
		if ( button ) {
			button.remove();
		}
		if ( this.io ) {
			this.io.disconnect();
		}
		if ( message && message.textContent.trim() ) {
			message.hidden = false;
		}
	};

	LoopGrid.prototype.initInfinite = function () {
		var self = this,
			anchor = this.root.querySelector( '.trad-loop-grid__load-more--infinite' );
		if ( ! anchor || ! window.IntersectionObserver ) {
			return;
		}
		this.io = new IntersectionObserver( function ( entries ) {
			entries.forEach( function ( entry ) {
				if ( entry.isIntersecting ) {
					self.loadMore();
				}
			} );
		}, { rootMargin: '0px 0px 300px 0px' } );
		this.io.observe( anchor );
	};

	LoopGrid.prototype.recheckInfinite = function () {
		var anchor = this.root.querySelector( '.trad-loop-grid__load-more--infinite' );
		if ( this.io && anchor ) {
			// Re-observing fires again if the anchor is still in view (short pages).
			this.io.unobserve( anchor );
			this.io.observe( anchor );
		}
	};

	LoopGrid.prototype.loadPage = function ( url ) {
		var self = this;
		if ( this.loading ) {
			return;
		}
		this.setLoading( true, true );

		this.fetchWidget( url )
			.then( function ( remote ) {
				if ( ! remote ) {
					window.location.href = url;
					return;
				}
				var nodes = Array.prototype.slice.call( remote.querySelectorAll( '.trad-loop-grid__items > .trad-loop-grid__item' ) );
				self.itemsEl.innerHTML = '';
				var added = self.adopt( nodes );

				var oldNav = self.root.querySelector( '.trad-loop-grid__pagination' ),
					newNav = remote.querySelector( '.trad-loop-grid__pagination' );
				if ( oldNav && newNav ) {
					oldNav.replaceWith( document.importNode( newNav, true ) );
				}

				self.setLoading( false );
				self.afterInsert( added );

				if ( self.settings.autoScroll ) {
					var top = self.root.getBoundingClientRect().top + window.pageYOffset - ( parseInt( self.settings.offset, 10 ) || 0 );
					window.scrollTo( { top: Math.max( 0, top ), behavior: 'smooth' } );
				}
			} )
			.catch( function () {
				window.location.href = url;
			} );
	};

	/* ------------------------------------------------------------ Boot */

	function boot( widget ) {
		var root = widget.querySelector( '.trad-loop-grid' );
		if ( ! root || root.tradLoopGrid ) {
			return;
		}
		root.tradLoopGrid = new LoopGrid( root, widget );
	}

	function bootAll() {
		document.querySelectorAll( '.elementor-widget-trad-loop-grid' ).forEach( boot );
	}

	if ( window.jQuery ) {
		window.jQuery( window ).on( 'elementor/frontend/init', function () {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/trad-loop-grid.default', function ( $scope ) {
				boot( $scope[ 0 ] );
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', bootAll );
	} else {
		bootAll();
	}
} )();
