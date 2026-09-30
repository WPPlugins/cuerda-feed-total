/* Preserve distribution choices across previews without touching other meta. */
( function ( wp ) {
	'use strict';
	const prefix = '_cuerda_post_exclude_';
	const previewIds = new Set();
	const saveVersions = new Map();
	const withoutChoices = ( meta ) => Object.fromEntries(
		Object.entries( meta || {} ).filter( ( [ key ] ) => ! key.startsWith( prefix ) )
	);

	wp.hooks.addFilter( 'editor.preSavePost', 'cuerda/post-control-preview', ( edits, options = {} ) => {
		if ( options.isPreview || options.isAutosave ) {
			previewIds.add( String( edits.id ) );
			return { ...edits, meta: withoutChoices( edits.meta ) };
		}
		previewIds.delete( String( edits.id ) );
		return edits;
	} );

	// Autosaves may merge stored meta back into the payload in core-data.
	wp.apiFetch.use( ( options, next ) => {
		const path = options.path || options.url || '';
		const match = path.match( /\/(\d+)(\/autosaves)?(?:\?|$)/ );
		const editor = wp.data.select( 'core/editor' );
		if ( ! match || ! editor || String( editor.getCurrentPostId() ) !== match[ 1 ] ||
			! options.data || ! [ 'POST', 'PUT', 'PATCH' ].includes( ( options.method || '' ).toUpperCase() ) ) {
			return next( options );
		}
		const version = ( saveVersions.get( match[ 1 ] ) || 0 ) + 1;
		saveVersions.set( match[ 1 ], version );
		// Public selectors also cover WordPress before the 6.7 preSavePost filter.
		if ( ! match[ 2 ] && ! previewIds.has( match[ 1 ] ) && ! editor.isPreviewingPost() && ! editor.isAutosavingPost() ) {
			return next( options );
		}
		previewIds.delete( match[ 1 ] );
		// A preview response must not erase unsaved choices in the entity store.
		const meta = editor.getEditedPostAttribute( 'meta' ) || {};
		const pending = Object.fromEntries( Object.entries( meta ).filter( ( [ key ] ) => key.startsWith( prefix ) ) );
		const type = editor.getCurrentPostType();
		const id = editor.getCurrentPostId();
		const request = {
			...options,
			headers: { ...options.headers, 'X-Cuerda-Post-Ctrl-Preview': '1' },
			data: { ...options.data, meta: withoutChoices( options.data.meta ) },
		};
		return next( request ).then( ( response ) => {
			// Core consumes the response first. Restore only choices unchanged during the request.
			setTimeout( () => {
				if ( editor.getCurrentPostId() !== id || saveVersions.get( match[ 1 ] ) !== version ) {
					return;
				}
				const current = editor.getEditedPostAttribute( 'meta' ) || {};
				const edited = wp.data.select( 'core' ).getEntityRecordEdits( 'postType', type, id );
				const restore = {};
				Object.keys( pending ).forEach( ( key ) => {
					if ( ! edited || ! edited.meta || ! Object.prototype.hasOwnProperty.call( edited.meta, key ) ) {
						restore[ key ] = pending[ key ];
					}
				} );
				if ( Object.keys( restore ).some( ( key ) => current[ key ] !== restore[ key ] ) ) {
					wp.data.dispatch( 'core' ).editEntityRecord( 'postType', type, id, { meta: { ...current, ...restore } } );
				}
			}, 0 );
			return response;
		} );
	} );
} )( window.wp );
