( function() {
	'use strict';

	const { __, _n, sprintf } = wp.i18n;
	const data = window.acuiManage;
	const root = document.getElementById( 'acui_sheet' );
	const form = document.getElementById( 'acui_manage_filters' );

	if ( ! root || ! data ) {
		return;
	}

	const ROW_HEIGHT = 36;
	const HEAD_WIDTH = 44;
	const BLOCK = 100;
	const SAVE_SIZE = 25;
	const NUMERIC = [ 'number' ];

	const columns = new Map( data.columns.map( ( column ) => [ column.key, column ] ) );

	const state = {
		index: [],
		list: [],
		position: new Map(),
		rows: new Map(),
		gone: new Set(),
		loading: new Map(),
		pending: new Map(),
		errors: new Map(),
		conflicts: new Map(),
		checked: new Set(),
		anchor: { row: 0, col: 0 },
		focus: { row: 0, col: 0 },
		undo: [],
		redo: [],
		saving: false,
		epoch: 0,
		filters: {},
		layout: startLayout(),
	};

	function startLayout() {
		const saved = data.layout || {};
		const chosen = ( saved.columns || [] ).filter( ( key ) => columns.has( key ) );

		return {
			columns: chosen.length ? chosen : data.defaults.filter( ( key ) => columns.has( key ) ),
			widths: Object.assign( {}, saved.widths ),
			sort: saved.sort || 'id',
			order: saved.order || 'desc',
		};
	}

	function el( tag, props, ...children ) {
		const node = document.createElement( tag );

		Object.entries( props || {} ).forEach( ( [ name, value ] ) => {
			if ( name.startsWith( 'on' ) ) {
				node.addEventListener( name.slice( 2 ), value );
			} else if ( name === 'class' ) {
				node.className = value;
			} else if ( name in node && typeof value !== 'string' ) {
				node[ name ] = value;
			} else if ( value !== null && value !== undefined ) {
				node.setAttribute( name, value );
			}
		} );

		children.flat( Infinity ).forEach( ( child ) => {
			if ( child !== null && child !== undefined && child !== false ) {
				node.append( child );
			}
		} );

		return node;
	}

	function icon( name ) {
		return el( 'span', { class: 'dashicons dashicons-' + name, 'aria-hidden': 'true' } );
	}

	function button( label, onclick, extra ) {
		return el( 'button', Object.assign( { type: 'button', class: 'button', onclick }, extra ), label );
	}

	function iconButton( name, label, onclick, extra ) {
		return el( 'button', Object.assign( { type: 'button', class: 'button acui-sheet-icon', title: label, 'aria-label': label, onclick }, extra ), icon( name ) );
	}


	async function request( action, fields ) {
		const response = await fetch( data.ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			body: new URLSearchParams( { action: 'acui_manage_' + action, security: data.nonce, ...fields } ),
		} );
		let result = null;

		try {
			result = await response.json();
		} catch ( error ) {
			result = null;
		}

		if ( ! result || ! result.success ) {
			throw new Error( result && result.data && result.data.message ? result.data.message : __( 'The server did not answer correctly. Check your connection, or reload the page if your session has expired.', 'import-users-from-csv-with-meta' ) );
		}

		return result.data;
	}

	const api = ( action, body ) => request( action, { data: JSON.stringify( body ) } );

	function failure( error ) {
		toast( error.message, 'error' );
	}

	function uuid() {
		const bytes = crypto.getRandomValues( new Uint8Array( 16 ) );

		return Array.from( bytes, ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
	}

	const toasts = el( 'div', { class: 'acui-sheet-toasts', role: 'status', 'aria-live': 'polite' } );

	function toast( message, type ) {
		const node = el( 'div', { class: 'acui-sheet-toast acui-sheet-toast-' + ( type || 'info' ) }, message );
		toasts.append( node );
		setTimeout( () => node.remove(), type === 'error' ? 9000 : 4500 );
	}

	function visible() {
		return state.layout.columns.map( ( key ) => columns.get( key ) ).filter( Boolean );
	}

	function width( column ) {
		return state.layout.widths[ column.key ] || column.width;
	}


	const cellKey = ( id, key ) => id + '|' + key;

	function isReadonly( id, column ) {
		const row = state.rows.get( id );

		return ! row || row.locked || Boolean( column.readonly ) || row.fixed.includes( column.key );
	}

	function stored( id, key ) {
		const row = state.rows.get( id );

		return row && key in row.values ? row.values[ key ] : '';
	}

	function value( id, key ) {
		const changes = state.pending.get( id );

		return changes && key in changes ? changes[ key ].v : stored( id, key );
	}

	const same = ( column, a, b ) => a === b;

	function put( id, key, next ) {
		const column = columns.get( key );
		const original = stored( id, key );
		const changes = state.pending.get( id ) || {};
		const base = key in changes ? changes[ key ].o : original;

		state.errors.delete( cellKey( id, key ) );
		state.conflicts.delete( cellKey( id, key ) );

		if ( same( column, next, base ) ) {
			delete changes[ key ];
		} else {
			changes[ key ] = { v: next, o: base };
		}

		if ( Object.keys( changes ).length ) {
			state.pending.set( id, changes );
		} else {
			state.pending.delete( id );
		}
	}

	function commit( edits, skipped = 0 ) {
		const steps = [];

		const apply = ( id, key, next ) => {
			const before = value( id, key );

			if ( before !== next ) {
				steps.push( [ id, key, before, next ] );
				put( id, key, next );
			}
		};
		const later = new Set( edits.filter( ( [ , key ] ) => columns.get( key ).type === 'state' ) );
		let rejected = skipped;

		edits.filter( ( edit ) => ! later.has( edit ) ).forEach( ( [ id, key, next ] ) => {
			apply( id, key, next );
			stateColumns.filter( ( column ) => column.country === key ).forEach( ( column ) => {
				if ( value( id, column.key ) !== '' && parse( column, value( id, column.key ), id ) === null ) {
					apply( id, column.key, '' );
				}
			} );
		} );
		later.forEach( ( [ id, key, next ] ) => {
			const code = parse( columns.get( key ), next, id );

			if ( code === null ) {
				rejected++;
			} else {
				apply( id, key, code );
			}
		} );
		state.skipped = rejected;
		reportSkipped( rejected );

		if ( steps.length ) {
			state.undo.push( steps );
			state.undo = state.undo.slice( -200 );
			state.redo = [];
		}

		refresh();

		return steps.length;
	}

	function travel( from, to, side ) {
		const steps = from.pop();

		if ( ! steps ) {
			return;
		}

		steps.forEach( ( step ) => put( step[ 0 ], step[ 1 ], step[ side ] ) );
		to.push( steps );

		const first = steps[ 0 ];
		const row = state.position.get( first[ 0 ] );
		const col = state.layout.columns.indexOf( first[ 1 ] );

		if ( row !== undefined && col !== -1 ) {
			select( row, col );
		}

		refresh();
	}

	const undo = () => travel( state.undo, state.redo, 2 );
	const redo = () => travel( state.redo, state.undo, 3 );

	function pendingCount() {
		let cells = 0;
		state.pending.forEach( ( changes ) => {
			cells += Object.keys( changes ).length;
		} );

		return cells;
	}

	const stateColumns = data.columns.filter( ( column ) => column.type === 'state' );
	const wanted = () => Array.from( new Set( state.layout.columns.concat( stateColumns.filter( ( column ) => state.layout.columns.includes( column.key ) || state.layout.columns.includes( column.country ) ).flatMap( ( column ) => [ column.key, column.country ] ) ) ) );

	function statesOf( id, column ) {
		const country = value( id, column.country );

		if ( country === '' ) {
			return {};
		}

		return country in data.states ? data.states[ country ] : null;
	}

	function display( column, raw, id ) {
		if ( raw === '' ) {
			return '';
		}

		if ( column.key === 'role' ) {
			return raw.split( ',' ).map( ( role ) => ( column.options.find( ( option ) => option[ 0 ] === role ) || [ role, role ] )[ 1 ] ).join( ', ' );
		}

		if ( column.type === 'state' ) {
			return ( statesOf( id, column ) || {} )[ raw ] || raw;
		}

		if ( column.type === 'select' ) {
			return ( column.names || {} )[ raw ] || ( column.options.find( ( option ) => option[ 0 ] === raw ) || [ raw, raw ] )[ 1 ];
		}

		return column.type === 'date' ? formatDate( raw ) : raw;
	}

	function formatDate( raw ) {
		const parts = raw.split( '-' );

		return parts.length === 3 ? ( data.dayFirst ? [ parts[ 2 ], parts[ 1 ], parts[ 0 ] ] : [ parts[ 1 ], parts[ 2 ], parts[ 0 ] ] ).join( '/' ) : raw;
	}

	function choose( options, text ) {
		const low = text.toLowerCase();
		const option = options.find( ( item ) => item[ 0 ].toLowerCase() === low ) || options.find( ( item ) => item[ 1 ].toLowerCase() === low );

		return option ? option[ 0 ] : null;
	}

	function parse( column, text, id ) {
		if ( column.type === 'longtext' ) {
			return text;
		}

		const clean = text.replace( /[\r\n]+/g, ' ' ).trim();

		if ( column.type === 'select' ) {
			return clean === '' ? choose( column.options.filter( ( option ) => option[ 0 ] === '' ), '' ) : choose( column.options, clean );
		}

		if ( column.type === 'state' ) {
			const states = statesOf( id, column );

			return clean === '' || ! states ? clean : choose( Object.entries( states ), clean );
		}

		return clean;
	}

	function rebuild() {
		state.list = state.index.map( ( id ) => ( { id } ) );
		state.position = new Map( state.index.map( ( id, row ) => [ id, row ] ) );

		const last = Math.max( 0, state.list.length - 1 );
		[ state.anchor, state.focus ].forEach( ( point ) => {
			point.row = Math.min( point.row, last );
		} );
	}

	function loadIndex() {
		const epoch = ++state.epoch;

		state.rows = new Map();
		state.gone = new Set();
		state.loading = new Map();
		state.checked = new Set();
		grid.classList.add( 'is-loading' );

		return api( 'index', { filters: state.filters, sort: state.layout.sort, order: state.layout.order } ).then( ( index ) => {
			if ( epoch !== state.epoch ) {
				return;
			}

			state.index = index;
			rebuild();
			select( 0, state.focus.col );
			state.picked = false;
			grid.scrollTop = 0;
			grid.classList.remove( 'is-loading' );
			redraw();
		} ).catch( ( error ) => {
			grid.classList.remove( 'is-loading' );
			failure( error );
		} );
	}

	function ready( id ) {
		const row = state.rows.get( id );

		return state.gone.has( id ) || ( row && wanted().every( ( key ) => key in row.values ) );
	}

	function fetchRows( ids ) {
		const epoch = state.epoch;
		const promise = api( 'rows', { ids, columns: wanted() } ).then( ( rows ) => {
			if ( epoch !== state.epoch ) {
				return;
			}

			const found = new Set();
			rows.forEach( ( row ) => {
				found.add( row.id );
				storeRow( row );
			} );
			ids.filter( ( id ) => ! found.has( id ) ).forEach( ( id ) => state.gone.add( id ) );
		} ).finally( () => {
			ids.forEach( ( id ) => {
				if ( state.loading.get( id ) === promise ) {
					state.loading.delete( id );
				}
			} );
		} );

		ids.forEach( ( id ) => state.loading.set( id, promise ) );

		return promise;
	}

	function storeRow( row ) {
		const previous = state.rows.get( row.id );
		const requested = Object.keys( row.values ).concat( 'role' );

		row.values = Object.assign( {}, previous ? previous.values : {}, row.values );
		row.fixed = Array.from( new Set( ( previous ? previous.fixed.filter( ( key ) => ! requested.includes( key ) ) : [] ).concat( row.fixed ) ) );
		state.rows.set( row.id, row );
	}

	async function ensure( ids, progress ) {
		const missing = ids.filter( ( id ) => ! ready( id ) );
		const waiting = new Set( missing.filter( ( id ) => state.loading.has( id ) ).map( ( id ) => state.loading.get( id ) ) );
		const request = missing.filter( ( id ) => ! state.loading.has( id ) );

		for ( let start = 0; start < request.length; start += BLOCK ) {
			await fetchRows( request.slice( start, start + BLOCK ) );

			if ( progress ) {
				progress( Math.min( request.length, start + BLOCK ), request.length );
			}
		}

		await Promise.all( waiting );
	}

	const grid = el( 'div', { class: 'acui-sheet-grid', tabindex: '0', role: 'grid', 'aria-label': __( 'Users', 'import-users-from-csv-with-meta' ), 'aria-multiselectable': 'true' } );
	const head = el( 'div', { class: 'acui-sheet-head', role: 'row' } );
	const body = el( 'div', { class: 'acui-sheet-body', role: 'presentation' } );
	const empty = el( 'div', { class: 'acui-sheet-empty' } );
	const toolbar = el( 'div', { class: 'acui-sheet-toolbar' } );
	const statusbar = el( 'div', { class: 'acui-sheet-status' } );

	grid.append( head, body );
	root.append( toolbar, grid, empty, statusbar, toasts );

	let drawn = new Map();
	let frame = 0;

	function template() {
		return HEAD_WIDTH + 'px ' + visible().map( ( column ) => width( column ) + 'px' ).join( ' ' );
	}

	function totalWidth() {
		return visible().reduce( ( sum, column ) => sum + width( column ), HEAD_WIDTH );
	}

	function frozen() {
		const col = state.layout.columns.indexOf( 'user_login' );

		return col > -1 && col < 3 ? col : -1;
	}

	function frozenLeft( col ) {
		return visible().slice( 0, col ).reduce( ( sum, column ) => sum + width( column ), HEAD_WIDTH );
	}

	function drawHead() {
		const fixed = frozen();

		head.style.gridTemplateColumns = template();
		head.style.width = totalWidth() + 'px';
		head.replaceChildren( el( 'div', { class: 'acui-sheet-corner', role: 'columnheader' }, el( 'input', {
			type: 'checkbox',
			'aria-label': __( 'Select all users', 'import-users-from-csv-with-meta' ),
			checked: state.index.length > 0 && state.checked.size === state.index.length,
			onchange: ( event ) => {
				state.checked = event.target.checked ? new Set( state.index ) : new Set();
				refresh();
			},
		} ) ) );

		visible().forEach( ( column, col ) => {
			const active = column.sort && column.sort === state.layout.sort;
			const cell = el( 'div', {
				class: 'acui-sheet-th' + ( col <= fixed ? ' is-frozen' : '' ) + ( NUMERIC.includes( column.type ) ? ' is-number' : '' ),
				role: 'columnheader',
				title: column.label,
				draggable: 'true',
				'aria-sort': active ? ( state.layout.order === 'asc' ? 'ascending' : 'descending' ) : 'none',
				onclick: ( event ) => {
					if ( event.target.closest( 'button, .acui-sheet-resize' ) || ! state.list.length ) {
						return;
					}

					state.anchor = { row: 0, col };
					state.focus = { row: state.list.length - 1, col };
					grid.focus( { preventScroll: true } );
					refresh();
				},
				ondragstart: ( event ) => event.dataTransfer.setData( 'text/acui-sheet', column.key ),
				ondragover: ( event ) => event.preventDefault(),
				ondrop: ( event ) => {
					event.preventDefault();
					moveColumn( event.dataTransfer.getData( 'text/acui-sheet' ), column.key );
				},
			}, el( 'span', { class: 'acui-sheet-th-label' }, column.label ) );

			if ( col <= fixed ) {
				cell.style.left = frozenLeft( col ) + 'px';
			}

			if ( column.sort ) {
				cell.append( el( 'button', {
					type: 'button',
					class: 'acui-sheet-sort' + ( active ? ' is-active' : '' ),
					/* translators: %s: column name */
					'aria-label': sprintf( __( 'Sort by %s', 'import-users-from-csv-with-meta' ), column.label ),
					onclick: () => {
						state.layout.order = active ? ( state.layout.order === 'asc' ? 'desc' : 'asc' ) : ( column.sort_first || 'asc' );
						state.layout.sort = column.sort;
						saveLayout();
						loadIndex();
					},
				}, icon( active ? ( state.layout.order === 'asc' ? 'arrow-up' : 'arrow-down' ) : 'sort' ) ) );
			}

			cell.append( el( 'span', { class: 'acui-sheet-resize', onpointerdown: ( event ) => resize( event, column ), draggable: 'false' } ) );
			head.append( cell );
		} );
	}

	function moveColumn( from, to ) {
		const keys = state.layout.columns;
		const source = keys.indexOf( from );
		const target = keys.indexOf( to );

		if ( source === -1 || target === -1 || source === target ) {
			return;
		}

		keys.splice( source, 1 );
		keys.splice( target, 0, from );
		saveLayout();
		redraw();
	}

	function resize( event, column ) {
		event.preventDefault();
		event.stopPropagation();

		const start = event.clientX;
		const initial = width( column );
		const cell = event.target.closest( '.acui-sheet-th' );
		cell.draggable = false;

		const move = ( moving ) => {
			state.layout.widths[ column.key ] = Math.min( 900, Math.max( 50, initial + moving.clientX - start ) );
			const layout = template();
			head.style.gridTemplateColumns = layout;
			drawn.forEach( ( row ) => {
				row.style.gridTemplateColumns = layout;
			} );
		};
		const stop = () => {
			document.removeEventListener( 'pointermove', move );
			document.removeEventListener( 'pointerup', stop );
			saveLayout();
			redraw();
		};

		document.addEventListener( 'pointermove', move );
		document.addEventListener( 'pointerup', stop );
	}

	function redraw() {
		state.focus.col = Math.min( state.focus.col, Math.max( 0, state.layout.columns.length - 1 ) );
		state.anchor.col = Math.min( state.anchor.col, Math.max( 0, state.layout.columns.length - 1 ) );
		drawn.forEach( ( row ) => row.remove() );
		drawn = new Map();
		refresh();
	}

	function refresh() {
		drawHead();
		body.style.height = state.list.length * ROW_HEIGHT + 'px';
		body.style.width = totalWidth() + 'px';
		grid.setAttribute( 'aria-rowcount', state.list.length + 1 );
		grid.hidden = ! state.list.length && ! grid.classList.contains( 'is-loading' );
		empty.hidden = ! grid.hidden;
		empty.textContent = __( 'No users match these filters.', 'import-users-from-csv-with-meta' );
		drawRows( true );
		drawBars();
	}

	let shown = { first: 0, last: 0 };

	function columnRange() {
		const list = visible();
		let left = HEAD_WIDTH;
		let first = -1;
		let last = 0;

		list.forEach( ( column, col ) => {
			const right = left + width( column );

			if ( right > grid.scrollLeft - 300 && left < grid.scrollLeft + grid.clientWidth + 300 ) {
				first = first === -1 ? col : first;
				last = col;
			}

			left = right;
		} );

		return { first: Math.max( 0, first ), last };
	}

	function drawRows( force ) {
		const range = columnRange();

		if ( ( range.first !== shown.first || range.last !== shown.last ) && ! editor ) {
			shown = range;
			force = true;
		}

		const first = Math.max( 0, Math.floor( grid.scrollTop / ROW_HEIGHT ) - 6 );
		const last = Math.min( state.list.length, Math.ceil( ( grid.scrollTop + grid.clientHeight ) / ROW_HEIGHT ) + 6 );

		drawn.forEach( ( node, row ) => {
			if ( force || row < first || row >= last ) {
				node.remove();
				drawn.delete( row );
			}
		} );

		const area = selection();
		const layout = template();
		const fixed = frozen();
		const needed = [];

		for ( let row = first; row < last; row++ ) {
			const item = state.list[ row ];

			if ( ! ready( item.id ) && ! state.loading.has( item.id ) ) {
				needed.push( item.id );
			}

			if ( ! drawn.has( row ) ) {
				const node = drawRow( row, item, area, layout, fixed );
				drawn.set( row, node );
				body.append( node );
			}
		}

		if ( needed.length ) {
			requestVisible();
		}
	}

	let timer = 0;

	function requestVisible() {
		clearTimeout( timer );
		timer = setTimeout( () => {
			const first = Math.max( 0, Math.floor( grid.scrollTop / ROW_HEIGHT ) - 20 );
			const ids = state.list.slice( first, first + BLOCK ).map( ( item ) => item.id ).filter( ( id ) => ! ready( id ) && ! state.loading.has( id ) );

			if ( ids.length ) {
				fetchRows( ids ).then( () => {
					drawRows( true );
					drawStatus();
				} ).catch( failure );
			}
		}, 80 );
	}

	function drawRow( row, item, area, layout, fixed ) {
		const record = state.rows.get( item.id );
		const gone = state.gone.has( item.id );
		const node = el( 'div', { class: 'acui-sheet-row' + ( gone ? ' is-gone' : '' ), role: 'row', 'aria-rowindex': String( row + 2 ) } );

		node.style.top = row * ROW_HEIGHT + 'px';
		node.style.gridTemplateColumns = layout;
		node.append( rowHead( item ) );

		visible().forEach( ( column, col ) => {
			if ( col > fixed && ( col < shown.first || col > shown.last ) ) {
				return;
			}

			const cell = drawCell( row, col, item, record, column, area );

			if ( col <= fixed ) {
				cell.classList.add( 'is-frozen' );
				cell.style.left = frozenLeft( col ) + 'px';
			}

			cell.style.gridRow = '1';
			cell.style.gridColumn = String( col + 2 );
			node.append( cell );
		} );

		return node;
	}

	function rowHead( item ) {
		return el( 'div', { class: 'acui-sheet-rowhead', role: 'rowheader' }, el( 'input', {
			type: 'checkbox',
			checked: state.checked.has( item.id ),
			/* translators: %d: user ID */
			'aria-label': sprintf( __( 'Select user %d', 'import-users-from-csv-with-meta' ), item.id ),
			onclick: ( event ) => {
				const row = state.position.get( item.id );

				if ( event.shiftKey && state.lastChecked !== undefined ) {
					state.index.slice( Math.min( row, state.lastChecked ), Math.max( row, state.lastChecked ) + 1 ).forEach( ( id ) => ( event.target.checked ? state.checked.add( id ) : state.checked.delete( id ) ) );
				} else {
					event.target.checked ? state.checked.add( item.id ) : state.checked.delete( item.id );
				}

				state.lastChecked = row;
				refresh();
			},
		} ) );
	}

	function drawCell( row, col, item, record, column, area ) {
		const id = item.id;
		const key = cellKey( id, column.key );
		const changes = state.pending.get( id );
		const changed = changes && column.key in changes;
		const classes = [ 'acui-sheet-cell', 'is-' + column.type ];
		const cell = el( 'div', { role: 'gridcell', id: 'acui-sheet-c-' + row + '-' + col } );
		const waiting = ! record || ! ( column.key in record.values );
		const raw = value( id, column.key );

		cell.dataset.row = row;
		cell.dataset.col = col;

		if ( NUMERIC.includes( column.type ) ) {
			classes.push( 'is-number' );
		}

		if ( row >= area.top && row <= area.bottom && col >= area.left && col <= area.right ) {
			classes.push( 'is-selected' );
			cell.setAttribute( 'aria-selected', 'true' );
		}

		if ( row === state.focus.row && col === state.focus.col ) {
			classes.push( 'is-focus' );
			grid.setAttribute( 'aria-activedescendant', cell.id );
		}

		if ( row === area.bottom && col === area.right ) {
			cell.append( fillHandle() );
		}

		if ( waiting && ! changed ) {
			classes.push( state.gone.has( id ) ? 'is-na' : 'is-waiting' );
		} else {
			if ( isReadonly( id, column ) ) {
				classes.push( 'is-readonly' );
				cell.setAttribute( 'aria-readonly', 'true' );
			}

			cell.prepend( el( 'span', { class: column.key === 'role' && raw ? 'acui-sheet-pill' : 'acui-sheet-text' }, display( column, raw, id ).replace( /\s+/g, ' ' ).slice( 0, 200 ) ) );

			if ( column.key === 'user_login' && record ) {
				cell.append( editLink( record ) );
			}
		}

		if ( changed ) {
			classes.push( 'is-changed' );
			/* translators: %s: value before the change */
			cell.title = sprintf( __( 'Before: %s', 'import-users-from-csv-with-meta' ), display( column, changes[ column.key ].o, id ) || __( '(empty)', 'import-users-from-csv-with-meta' ) );
		}

		if ( state.errors.has( key ) ) {
			classes.push( 'is-error' );
			cell.title = state.errors.get( key );
		}

		if ( state.conflicts.has( key ) ) {
			classes.push( 'is-conflict' );
			/* translators: %s: current value */
			cell.title = sprintf( __( 'This changed on the site while you were editing. Current value: %s', 'import-users-from-csv-with-meta' ), display( column, state.conflicts.get( key ), id ) || __( '(empty)', 'import-users-from-csv-with-meta' ) );
		}

		cell.className = classes.join( ' ' );

		return cell;
	}

	function editLink( record ) {
		const label = __( 'Edit user', 'import-users-from-csv-with-meta' );
		const keep = ( event ) => event.stopPropagation();

		return el( 'a', { class: 'acui-sheet-view', href: record.edit, target: '_blank', rel: 'noopener', title: label, 'aria-label': label, tabindex: '-1', onpointerdown: keep, ondblclick: keep }, icon( 'external' ) );
	}

	function selection() {
		return {
			top: Math.min( state.anchor.row, state.focus.row ),
			bottom: Math.max( state.anchor.row, state.focus.row ),
			left: Math.min( state.anchor.col, state.focus.col ),
			right: Math.max( state.anchor.col, state.focus.col ),
		};
	}

	function select( row, col, extend ) {
		state.picked = true;
		state.focus = {
			row: Math.max( 0, Math.min( state.list.length - 1, row ) ),
			col: Math.max( 0, Math.min( state.layout.columns.length - 1, col ) ),
		};

		if ( ! extend ) {
			state.anchor = Object.assign( {}, state.focus );
		}
	}

	function move( row, col, extend ) {
		select( row, col, extend );
		reveal();
		drawRows( false );
		paint();
		drawStatus();
	}

	function paint() {
		const area = selection();

		body.querySelectorAll( '.acui-sheet-fill' ).forEach( ( handle ) => handle.remove() );
		drawn.forEach( ( node, row ) => {
			node.querySelectorAll( '.acui-sheet-cell' ).forEach( ( cell ) => {
				const col = Number( cell.dataset.col );
				const selected = row >= area.top && row <= area.bottom && col >= area.left && col <= area.right;
				const focused = row === state.focus.row && col === state.focus.col;

				cell.classList.toggle( 'is-selected', selected );
				cell.classList.toggle( 'is-focus', focused );
				selected ? cell.setAttribute( 'aria-selected', 'true' ) : cell.removeAttribute( 'aria-selected' );

				if ( focused ) {
					grid.setAttribute( 'aria-activedescendant', cell.id );
				}

				if ( row === area.bottom && col === area.right ) {
					cell.append( fillHandle() );
				}
			} );
		} );
	}

	function fillHandle() {
		return el( 'span', { class: 'acui-sheet-fill', title: __( 'Drag to fill', 'import-users-from-csv-with-meta' ) } );
	}

	function reveal() {
		const top = state.focus.row * ROW_HEIGHT;
		const space = grid.clientHeight - head.offsetHeight;

		if ( top < grid.scrollTop ) {
			grid.scrollTop = top;
		} else if ( top + ROW_HEIGHT > grid.scrollTop + space ) {
			grid.scrollTop = top + ROW_HEIGHT - space;
		}

		const fixed = frozen();

		if ( state.focus.col <= fixed ) {
			return;
		}

		const left = frozenLeft( state.focus.col );
		const right = left + width( visible()[ state.focus.col ] );
		const edge = fixed > -1 ? frozenLeft( fixed + 1 ) : HEAD_WIDTH;

		if ( left - edge < grid.scrollLeft ) {
			grid.scrollLeft = left - edge;
		} else if ( right > grid.scrollLeft + grid.clientWidth ) {
			grid.scrollLeft = right - grid.clientWidth;
		}
	}

	grid.addEventListener( 'scroll', () => {
		if ( ! frame ) {
			frame = requestAnimationFrame( () => {
				frame = 0;
				drawRows( false );
			} );
		}
	} );

	function fit() {
		const top = root.getBoundingClientRect().top + window.scrollY;
		const next = Math.max( 420, Math.floor( window.innerHeight - top - 16 ) ) + 'px';

		if ( root.style.height !== next ) {
			root.style.height = next;
		}

		drawRows( false );
	}

	window.addEventListener( 'resize', fit );
	new ResizeObserver( () => requestAnimationFrame( fit ) ).observe( document.getElementById( 'wpbody-content' ) );

	function pointCell( event ) {
		const target = document.elementFromPoint( event.clientX, event.clientY );
		const cell = target && target.closest( '.acui-sheet-cell' );

		return cell && grid.contains( cell ) ? { row: Number( cell.dataset.row ), col: Number( cell.dataset.col ) } : null;
	}

	function drag( onmove, onstop ) {
		const step = ( event ) => {
			const bounds = grid.getBoundingClientRect();

			if ( event.clientY > bounds.bottom - 20 ) {
				grid.scrollTop += ROW_HEIGHT;
			} else if ( event.clientY < bounds.top + 50 ) {
				grid.scrollTop -= ROW_HEIGHT;
			}

			const point = pointCell( event );

			if ( point ) {
				onmove( point );
			}
		};
		const stop = () => {
			document.removeEventListener( 'pointermove', step );
			document.removeEventListener( 'pointerup', stop );
			onstop();
		};

		document.addEventListener( 'pointermove', step );
		document.addEventListener( 'pointerup', stop );
	}

	body.addEventListener( 'pointerdown', ( event ) => {
		if ( event.button !== 0 || event.target.closest( '.acui-sheet-editor' ) ) {
			return;
		}

		if ( event.target.closest( '.acui-sheet-fill' ) ) {
			event.preventDefault();

			const source = selection();
			let target = source.bottom;

			drag( ( point ) => {
				target = Math.max( source.bottom, point.row );
				state.anchor = { row: source.top, col: source.left };
				state.focus = { row: target, col: source.right };
				drawRows( false );
				paint();
			}, () => {
				if ( target > source.bottom ) {
					fillDown( source, target );
				}
			} );
			return;
		}

		const cell = event.target.closest( '.acui-sheet-cell' );

		if ( ! cell ) {
			return;
		}

		event.preventDefault();
		closeEditor( true );
		grid.focus( { preventScroll: true } );
		move( Number( cell.dataset.row ), Number( cell.dataset.col ), event.shiftKey );

		drag( ( point ) => {
			if ( point.row !== state.focus.row || point.col !== state.focus.col ) {
				select( point.row, point.col, true );
				drawRows( false );
				paint();
			}
		}, drawStatus );
	} );

	body.addEventListener( 'dblclick', ( event ) => {
		if ( event.target.closest( '.acui-sheet-cell' ) && ! event.target.closest( '.acui-sheet-editor' ) ) {
			edit();
		}
	} );

	async function rangeIds( top, bottom ) {
		const ids = state.list.slice( top, bottom + 1 ).map( ( item ) => item.id );
		const missing = ids.filter( ( id ) => ! ready( id ) ).length;

		if ( missing > BLOCK ) {
			const progress = progressDialog( __( 'Loading users…', 'import-users-from-csv-with-meta' ) );

			try {
				await ensure( ids, progress.update );
			} finally {
				progress.close();
			}
		} else {
			await ensure( ids );
		}

		return ids;
	}

	async function fillDown( source, target ) {
		try {
			const ids = await rangeIds( source.top, target );
			const height = source.bottom - source.top + 1;
			const edits = [];
			let skipped = 0;

			for ( let row = height; row < ids.length; row++ ) {
				for ( let col = source.left; col <= source.right; col++ ) {
					const column = visible()[ col ];

					if ( isReadonly( ids[ row ], column ) ) {
						skipped++;
					} else {
						edits.push( [ ids[ row ], column.key, value( ids[ row % height ], column.key ) ] );
					}
				}
			}

			commit( edits, skipped );
		} catch ( error ) {
			failure( error );
		}
	}

	function reportSkipped( count ) {
		if ( count ) {
			/* translators: %d: number of cells */
			toast( sprintf( _n( '%d cell was skipped because it cannot be edited or the value is not valid.', '%d cells were skipped because they cannot be edited or the value is not valid.', count, 'import-users-from-csv-with-meta' ), count ) );
		}
	}

	async function clearSelection() {
		const area = selection();

		try {
			const ids = await rangeIds( area.top, area.bottom );
			const edits = [];
			let skipped = 0;

			ids.forEach( ( id ) => {
				for ( let col = area.left; col <= area.right; col++ ) {
					const column = visible()[ col ];
					const blank = parse( column, '' );

					if ( isReadonly( id, column ) || blank === null || column.required || column.key === 'role' ) {
						skipped++;
					} else {
						edits.push( [ id, column.key, blank ] );
					}
				}
			} );

			commit( edits, skipped );
		} catch ( error ) {
			failure( error );
		}
	}

	grid.addEventListener( 'keydown', ( event ) => {
		if ( event.target !== grid || ! state.list.length ) {
			return;
		}

		const { row, col } = state.focus;
		const control = event.ctrlKey || event.metaKey;
		const page = Math.max( 1, Math.floor( grid.clientHeight / ROW_HEIGHT ) - 2 );
		const lastRow = state.list.length - 1;
		const lastCol = state.layout.columns.length - 1;
		const key = event.key.length === 1 ? event.key.toLowerCase() : event.key;
		const extend = event.shiftKey;

		const moves = {
			ArrowUp: () => move( control ? 0 : row - 1, col, extend ),
			ArrowDown: () => move( control ? lastRow : row + 1, col, extend ),
			ArrowLeft: () => move( row, control ? 0 : col - 1, extend ),
			ArrowRight: () => move( row, control ? lastCol : col + 1, extend ),
			PageUp: () => move( row - page, col, extend ),
			PageDown: () => move( row + page, col, extend ),
			Home: () => move( control ? 0 : row, 0, extend ),
			End: () => move( control ? lastRow : row, lastCol, extend ),
			Enter: () => edit(),
			F2: () => edit(),
			Delete: () => clearSelection(),
			Backspace: () => clearSelection(),
		};

		if ( key === 'Tab' ) {
			const next = extend ? col - 1 : col + 1;

			if ( next >= 0 && next <= lastCol ) {
				event.preventDefault();
				move( row, next );
			}

			return;
		}

		if ( moves[ key ] ) {
			event.preventDefault();
			moves[ key ]();
			return;
		}

		if ( control && ! event.altKey ) {
			const commands = {
				z: () => ( extend ? redo() : undo() ),
				y: redo,
				s: save,
				a: () => {
					state.anchor = { row: 0, col: 0 };
					state.focus = { row: lastRow, col: lastCol };
					refresh();
				},
				d: () => {
					const area = selection();

					if ( area.bottom > area.top ) {
						fillDown( { top: area.top, bottom: area.top, left: area.left, right: area.right }, area.bottom );
					}
				},
			};

			if ( commands[ key ] ) {
				event.preventDefault();
				commands[ key ]();
			}

			return;
		}

		if ( ( event.key.length === 1 && ! event.altKey ) || event.key === 'Dead' || ( event.key.length === 1 && event.getModifierState( 'AltGraph' ) ) ) {
			edit( true, event );
		}
	} );

	let editor = null;

	function closeEditor( accept ) {
		if ( ! editor ) {
			return false;
		}

		const current = editor;
		editor = null;

		let valid = true;

		if ( accept ) {
			const text = current.input.value;
			const next = text === current.start ? value( current.id, current.column.key ) : parse( current.column, text, current.id );

			if ( next === null || ( current.column.required && next === '' ) ) {
				valid = false;
				toast( __( 'That value is not valid for this column.', 'import-users-from-csv-with-meta' ), 'error' );
			} else {
				commit( [ [ current.id, current.column.key, next ] ] );
			}
		}

		drawRows( true );
		grid.focus( { preventScroll: true } );

		return valid;
	}

	function edit( replace, event ) {
		const { row, col } = state.focus;
		const column = visible()[ col ];
		const item = state.list[ row ];

		if ( ! item || ! ready( item.id ) ) {
			return;
		}

		const raw = value( item.id, column.key );

		if ( isReadonly( item.id, column ) ) {
			toast( column.readonly ? __( 'This column is read-only.', 'import-users-from-csv-with-meta' ) : __( 'This field cannot be edited here: it has several values or you are not allowed to change it.', 'import-users-from-csv-with-meta' ) );
			return;
		}

		if ( column.type === 'longtext' || /[\r\n]/.test( raw ) ) {
			if ( event ) {
				event.preventDefault();
			}

			editText( item.id, column );
			return;
		}

		reveal();
		drawRows( false );

		const cell = document.getElementById( 'acui-sheet-c-' + row + '-' + col );

		if ( ! cell ) {
			return;
		}

		let input;

		const states = column.type === 'state' ? statesOf( item.id, column ) : null;

		if ( states && ! Object.keys( states ).length ) {
			toast( value( item.id, column.country ) === '' ? __( 'Choose the country first.', 'import-users-from-csv-with-meta' ) : __( 'This country has no states in WooCommerce.', 'import-users-from-csv-with-meta' ) );
			return;
		}

		if ( column.type === 'select' || states ) {
			if ( event ) {
				event.preventDefault();
			}

			const allowed = states ? [ [ '', '—' ] ].concat( Object.entries( states ) ) : column.options;
			const options = allowed.some( ( option ) => option[ 0 ] === raw ) ? allowed : [ [ raw, display( column, raw, item.id ) ] ].concat( allowed );

			input = el( 'select', { class: 'acui-sheet-editor' }, options.map( ( option ) => el( 'option', { value: option[ 0 ] }, option[ 1 ] ) ) );
			input.value = raw;
			input.addEventListener( 'change', () => closeEditor( true ) );
		} else {
			input = el( 'input', { class: 'acui-sheet-editor', type: 'text' } );

			if ( ! replace ) {
				input.value = raw;
			}
		}

		input.setAttribute( 'aria-label', column.label );
		cell.replaceChildren( input );
		editor = { input, id: item.id, column, start: replace ? null : input.value };
		input.focus();

		if ( input.select && ! replace ) {
			input.select();
		}

		input.addEventListener( 'blur', () => {
			if ( editor && editor.input === input ) {
				closeEditor( true );
			}
		} );

		input.addEventListener( 'keydown', ( pressed ) => {
			pressed.stopPropagation();

			if ( pressed.isComposing ) {
				return;
			}

			if ( pressed.key === 'Escape' ) {
				pressed.preventDefault();
				closeEditor( false );
			} else if ( pressed.key === 'Enter' ) {
				pressed.preventDefault();

				if ( closeEditor( true ) ) {
					move( row + ( pressed.shiftKey ? -1 : 1 ), col );
				}
			} else if ( pressed.key === 'Tab' ) {
				pressed.preventDefault();

				if ( closeEditor( true ) ) {
					move( row, col + ( pressed.shiftKey ? -1 : 1 ) );
				}
			} else if ( pressed.key.toLowerCase() === 's' && ( pressed.ctrlKey || pressed.metaKey ) ) {
				pressed.preventDefault();

				if ( closeEditor( true ) ) {
					save();
				}
			}
		} );
	}

	function dialog( title, content, actions, options ) {
		const node = el( 'dialog', { class: 'acui-sheet-dialog' + ( options && options.wide ? ' is-wide' : '' ), 'aria-label': title } );
		const close = () => {
			if ( options && options.onclose ) {
				options.onclose();
			}

			node.close();
			node.remove();

			if ( options && options.floating ) {
				document.getElementById( 'wpwrap' ).inert = false;
			}

			grid.focus( { preventScroll: true } );
		};

		node.append(
			el( 'header', {}, el( 'h2', {}, title ), options && options.locked ? null : iconButton( 'no-alt', __( 'Close', 'import-users-from-csv-with-meta' ), close ) ),
			el( 'div', { class: 'acui-sheet-dialog-body' }, content ),
			el( 'footer', {}, ( actions || [] ).map( ( action ) => button( action.label, () => {
				if ( action.run() !== false ) {
					close();
				}
			}, { class: 'button' + ( action.primary ? ' button-primary' : '' ) } ) ) )
		);
		node.addEventListener( 'cancel', ( event ) => {
			event.preventDefault();

			if ( ! options || ! options.locked ) {
				close();
			}
		} );
		document.body.append( node );

		if ( options && options.floating ) {
			const page = document.getElementById( 'wpwrap' );

			node.classList.add( 'is-floating' );
			node.addEventListener( 'keydown', ( event ) => {
				if ( event.key === 'Escape' && ! event.defaultPrevented ) {
					event.preventDefault();
					close();
				}
			} );
			page.inert = true;
			node.show();
		} else {
			node.showModal();
		}

		return { node, close };
	}

	function confirmDialog( title, text, label ) {
		return new Promise( ( resolve ) => {
			const opened = dialog( title, el( 'p', {}, text ), [
				{ label: __( 'Cancel', 'import-users-from-csv-with-meta' ), run: () => resolve( false ) },
				{ label, primary: true, run: () => resolve( true ) },
			] );
			opened.node.addEventListener( 'close', () => resolve( false ) );
		} );
	}

	function progressDialog( title ) {
		const bar = el( 'progress', { max: 1, value: 0 } );
		const opened = dialog( title, bar, [], { locked: true } );

		return {
			update: ( done, total ) => {
				bar.value = total ? done / total : 1;
			},
			close: opened.close,
		};
	}

	function rowTitle( id ) {
		return value( id, 'user_login' ) || value( id, 'user_email' ) || '#' + id;
	}

	function editText( id, column ) {
		const area = el( 'textarea', { rows: 14, 'aria-label': column.label } );
		area.value = value( id, column.key );

		dialog( column.label, [ el( 'p', { class: 'acui-sheet-hint' }, rowTitle( id ) ), area ], [
			{ label: __( 'Cancel', 'import-users-from-csv-with-meta' ), run: () => {} },
			{ label: __( 'Apply', 'import-users-from-csv-with-meta' ), primary: true, run: () => {
				commit( [ [ id, column.key, area.value ] ] );
			} },
		], { wide: true } );
		area.focus();
	}

	function toTsv( rows ) {
		return rows.map( ( cells ) => cells.map( ( cell ) => ( /[\t\n"]/.test( cell ) ? '"' + cell.replace( /"/g, '""' ) + '"' : cell ) ).join( '\t' ) ).join( '\n' );
	}

	function fromTsv( text ) {
		const rows = [ [ '' ] ];
		let quoted = false;

		text = text.replace( /\r\n?/g, '\n' ).replace( /\n$/, '' );

		for ( let i = 0; i < text.length; i++ ) {
			const row = rows[ rows.length - 1 ];
			const char = text[ i ];

			if ( quoted ) {
				if ( char === '"' && text[ i + 1 ] === '"' ) {
					row[ row.length - 1 ] += '"';
					i++;
				} else if ( char === '"' ) {
					quoted = false;
				} else {
					row[ row.length - 1 ] += char;
				}
			} else if ( char === '"' && row[ row.length - 1 ] === '' && closes( text, i ) ) {
				quoted = true;
			} else if ( char === '\t' ) {
				row.push( '' );
			} else if ( char === '\n' ) {
				rows.push( [ '' ] );
			} else {
				row[ row.length - 1 ] += char;
			}
		}

		return rows;
	}

	function closes( text, start ) {
		for ( let i = start + 1; i < text.length; i++ ) {
			if ( text[ i ] === '"' ) {
				if ( text[ i + 1 ] === '"' ) {
					i++;
				} else {
					return i + 1 === text.length || text[ i + 1 ] === '\t' || text[ i + 1 ] === '\n';
				}
			}
		}

		return false;
	}

	function copyText() {
		const area = selection();
		const items = state.list.slice( area.top, area.bottom + 1 );

		if ( items.some( ( item ) => ! ready( item.id ) ) ) {
			rangeIds( area.top, area.bottom ).then( () => toast( __( 'The users are loaded now. Copy again.', 'import-users-from-csv-with-meta' ) ) ).catch( failure );
			return null;
		}

		return toTsv( items.map( ( item ) => visible().slice( area.left, area.right + 1 ).map( ( column ) => display( column, value( item.id, column.key ), item.id ) ) ) );
	}

	function onGrid() {
		return document.activeElement === grid && state.list.length > 0;
	}

	document.addEventListener( 'copy', ( event ) => {
		if ( ! onGrid() ) {
			return;
		}

		const text = copyText();
		event.preventDefault();

		if ( text !== null ) {
			event.clipboardData.setData( 'text/plain', text );
		}
	} );

	document.addEventListener( 'cut', ( event ) => {
		if ( ! onGrid() ) {
			return;
		}

		const text = copyText();
		event.preventDefault();

		if ( text !== null ) {
			event.clipboardData.setData( 'text/plain', text );
			clearSelection();
		}
	} );

	document.addEventListener( 'paste', ( event ) => {
		if ( onGrid() ) {
			event.preventDefault();
			paste( event.clipboardData.getData( 'text/plain' ) );
		}
	} );

	async function paste( text ) {
		const cells = fromTsv( text );
		const area = selection();
		const height = cells.length;
		const across = Math.max( ...cells.map( ( row ) => row.length ) );
		const rows = area.bottom - area.top + 1;
		const cols = area.right - area.left + 1;
		const tallest = rows % height === 0 ? rows : height;
		const widest = cols % across === 0 ? cols : across;
		const bottom = Math.min( state.list.length - 1, area.top + tallest - 1 );
		const right = Math.min( state.layout.columns.length - 1, area.left + widest - 1 );

		try {
			const ids = await rangeIds( area.top, bottom );
			const edits = [];
			let skipped = 0;

			ids.forEach( ( id, row ) => {
				for ( let col = area.left; col <= right; col++ ) {
					const column = visible()[ col ];
					const source = cells[ row % height ][ ( col - area.left ) % across ];

					if ( source === undefined ) {
						continue;
					}

					const next = isReadonly( id, column ) ? null : ( column.type === 'state' ? source.trim() : parse( column, source ) );

					if ( next === null || ( column.required && next === '' ) ) {
						skipped++;
					} else {
						edits.push( [ id, column.key, next ] );
					}
				}
			} );

			state.anchor = { row: area.top, col: area.left };
			state.focus = { row: bottom, col: right };
			commit( edits, skipped );

			if ( area.top + tallest > state.list.length ) {
				toast( __( 'The pasted data has more rows than the table. The extra rows were ignored.', 'import-users-from-csv-with-meta' ) );
			}
		} catch ( error ) {
			failure( error );
		}
	}

	async function save() {
		if ( state.saving || ! state.pending.size ) {
			return;
		}

		state.saving = true;
		state.errors.clear();
		state.conflicts.clear();

		const batch = uuid();
		const ids = Array.from( state.pending.keys() );
		const progress = progressDialog( __( 'Saving changes…', 'import-users-from-csv-with-meta' ) );
		let saved = 0;

		try {
			for ( let start = 0; start < ids.length; start += SAVE_SIZE ) {
				const items = ids.slice( start, start + SAVE_SIZE ).map( ( id ) => ( { id, changes: state.pending.get( id ) } ) );
				const results = await api( 'save', { batch, items, columns: wanted() } );

				results.forEach( ( result ) => {
					saved += result.saved.length;
					settle( result );
				} );
				progress.update( start + items.length, ids.length );
			}
		} catch ( error ) {
			failure( error );
		}

		progress.close();
		state.saving = false;
		refresh();

		if ( saved ) {
			/* translators: %d: number of cells */
			toast( sprintf( _n( '%d change saved.', '%d changes saved.', saved, 'import-users-from-csv-with-meta' ), saved ), 'success' );
		}

		if ( state.errors.size ) {
			/* translators: %d: number of cells */
			toast( sprintf( _n( '%d cell could not be saved. It is marked in red: hover over it to see why.', '%d cells could not be saved. They are marked in red: hover over them to see why.', state.errors.size, 'import-users-from-csv-with-meta' ), state.errors.size ), 'error' );
			jump( Array.from( state.errors.keys() )[ 0 ] );
		}

		if ( state.conflicts.size ) {
			solveConflicts();
		}
	}

	function settle( result ) {
		const changes = state.pending.get( result.id ) || {};

		if ( result.row ) {
			storeRow( result.row );
		}

		result.saved.forEach( ( key ) => {
			delete changes[ key ];
		} );
		Object.entries( result.errors ).forEach( ( [ key, message ] ) => state.errors.set( cellKey( result.id, key ), message ) );
		Object.entries( result.conflicts ).forEach( ( [ key, current ] ) => state.conflicts.set( cellKey( result.id, key ), current ) );

		if ( ! Object.keys( changes ).length ) {
			state.pending.delete( result.id );
		}
	}

	function splitKey( key ) {
		const cut = key.indexOf( '|' );

		return [ Number( key.slice( 0, cut ) ), key.slice( cut + 1 ) ];
	}

	function jump( key ) {
		const [ id, column ] = splitKey( key );
		const row = state.position.get( id );
		const col = state.layout.columns.indexOf( column );

		if ( row !== undefined && col !== -1 ) {
			move( row, col );
		}
	}

	function solveConflicts() {
		const entries = Array.from( state.conflicts.entries() );
		const table = el( 'table', { class: 'widefat striped' },
			el( 'thead', {}, el( 'tr', {}, [ __( 'User', 'import-users-from-csv-with-meta' ), __( 'Column', 'import-users-from-csv-with-meta' ), __( 'Saved now', 'import-users-from-csv-with-meta' ), __( 'Your value', 'import-users-from-csv-with-meta' ) ].map( ( label ) => el( 'th', {}, label ) ) ) ),
			el( 'tbody', {}, entries.slice( 0, 200 ).map( ( [ key, current ] ) => {
				const [ id, name ] = splitKey( key );
				const column = columns.get( name );

				return el( 'tr', {}, [ rowTitle( id ), column.label, shorten( display( column, current, id ) ), shorten( display( column, value( id, name ), id ) ) ].map( ( text ) => el( 'td', {}, text ) ) );
			} ) )
		);

		dialog( __( 'These values changed while you were editing', 'import-users-from-csv-with-meta' ), [
			el( 'p', {}, __( 'These cells were changed on the site after you loaded them. Nothing has been overwritten.', 'import-users-from-csv-with-meta' ) ),
			table,
		], [
			{ label: __( 'Keep the saved values', 'import-users-from-csv-with-meta' ), run: () => {
				entries.forEach( ( [ key, current ] ) => {
					const [ id, name ] = splitKey( key );
					put( id, name, state.pending.get( id )[ name ].o );

					if ( state.rows.has( id ) ) {
						state.rows.get( id ).values[ name ] = current;
					}
				} );
				refresh();
			} },
			{ label: __( 'Save my values anyway', 'import-users-from-csv-with-meta' ), primary: true, run: () => {
				entries.forEach( ( [ key, current ] ) => {
					const [ id, name ] = splitKey( key );
					state.pending.get( id )[ name ].o = current;
				} );
				state.conflicts.clear();
				setTimeout( save );
			} },
		], { wide: true } );
	}

	function shorten( text ) {
		const clean = text.replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).trim();

		return clean === '' ? __( '(empty)', 'import-users-from-csv-with-meta' ) : clean.slice( 0, 120 );
	}

	async function discard() {
		const count = pendingCount();

		/* translators: %d: number of cells */
		const warning = sprintf( _n( '%d unsaved change will be lost.', '%d unsaved changes will be lost.', count, 'import-users-from-csv-with-meta' ), count );

		if ( await confirmDialog( __( 'Discard changes', 'import-users-from-csv-with-meta' ), warning, __( 'Discard', 'import-users-from-csv-with-meta' ) ) ) {
			state.pending.clear();
			state.errors.clear();
			state.conflicts.clear();
			state.undo = [];
			state.redo = [];
			refresh();
		}
	}

	const operations = [
		{
			id: 'set',
			label: __( 'Set to', 'import-users-from-csv-with-meta' ),
			fits: () => true,
			fields: ( column, field ) => [ field( 'value', __( 'Value', 'import-users-from-csv-with-meta' ), column.type === 'select' ? el( 'select', {}, column.options.map( ( option ) => el( 'option', { value: option[ 0 ] }, option[ 1 ] ) ) ) : el( column.type === 'longtext' ? 'textarea' : 'input', column.type === 'longtext' ? { rows: 4 } : { type: 'text' } ) ) ].concat( column.type === 'state' ? el( 'p', { class: 'acui-sheet-hint' }, __( 'Name or code of the state. Users whose country does not have it are skipped.', 'import-users-from-csv-with-meta' ) ) : [] ),
			valid: ( column, settings ) => ( column.type === 'state' ? settings.value.trim() !== '' : parse( column, settings.value ) !== null && ( column.type === 'select' || settings.value.trim() !== '' ) ),
			compute: ( id, column, settings ) => ( column.type === 'state' ? settings.value.trim() : parse( column, settings.value ) ),
		},
		{
			id: 'replace',
			label: __( 'Find and replace', 'import-users-from-csv-with-meta' ),
			fits: ( column ) => ! [ 'select', 'state' ].includes( column.type ),
			fields: ( column, field ) => [ field( 'find', __( 'Find', 'import-users-from-csv-with-meta' ), el( 'input', { type: 'text' } ) ), field( 'value', __( 'Replace with', 'import-users-from-csv-with-meta' ), el( 'input', { type: 'text' } ) ) ],
			valid: ( column, settings ) => settings.find !== '',
			compute: ( id, column, settings ) => value( id, column.key ).split( settings.find ).join( settings.value ),
		},
		{
			id: 'clear',
			label: __( 'Empty', 'import-users-from-csv-with-meta' ),
			fits: ( column ) => column.key !== 'role' && ! column.required,
			fields: () => [],
			valid: () => true,
			compute: () => '',
		},
	];

	function scopeSelect( area ) {
		const rows = area ? area.bottom - area.top + 1 : 0;

		return el( 'select', {},
			/* translators: %d: number of users */
			state.checked.size ? el( 'option', { value: 'checked' }, sprintf( _n( '%d ticked user', '%d ticked users', state.checked.size, 'import-users-from-csv-with-meta' ), state.checked.size ) ) : null,
			/* translators: %d: number of rows */
			area ? el( 'option', { value: 'selection' }, sprintf( _n( '%d selected row', '%d selected rows', rows, 'import-users-from-csv-with-meta' ), rows ) ) : null,
			/* translators: %d: number of users */
			el( 'option', { value: 'all' }, sprintf( _n( 'The only user in the table', 'All %d users in the table', state.index.length, 'import-users-from-csv-with-meta' ), state.index.length ) )
		);
	}

	function scopeIds( scope, area ) {
		if ( scope === 'checked' ) {
			return state.index.filter( ( id ) => state.checked.has( id ) );
		}

		return scope === 'selection' ? state.index.slice( area.top, area.bottom + 1 ) : state.index.slice();
	}

	function bulkDialog() {
		const editable = visible().filter( ( column ) => ! column.readonly );
		const area = selection();
		const current = visible()[ state.focus.col ];

		if ( ! editable.length ) {
			toast( __( 'Show at least one editable column first.', 'import-users-from-csv-with-meta' ) );
			return;
		}

		const scope = scopeSelect( area );
		const target = el( 'select', {}, editable.map( ( column ) => el( 'option', { value: column.key }, column.label ) ) );
		const picker = el( 'select', {} );
		const fields = el( 'div', { class: 'acui-sheet-fields' } );
		const operation = () => operations.find( ( item ) => item.id === picker.value );
		let controls = {};

		target.value = current && editable.includes( current ) ? current.key : editable[ 0 ].key;

		const field = ( name, label, input ) => {
			controls[ name ] = input;

			return el( 'label', {}, el( 'span', {}, label ), input );
		};
		const drawFields = () => {
			controls = {};
			fields.replaceChildren( ...operation().fields( columns.get( target.value ), field ) );
		};
		const drawOperations = () => {
			picker.replaceChildren( ...operations.filter( ( item ) => item.fits( columns.get( target.value ) ) ).map( ( item ) => el( 'option', { value: item.id }, item.label ) ) );
			drawFields();
		};

		target.addEventListener( 'change', drawOperations );
		picker.addEventListener( 'change', drawFields );
		drawOperations();

		dialog( __( 'Bulk edit', 'import-users-from-csv-with-meta' ), el( 'div', { class: 'acui-sheet-form' },
			el( 'label', {}, el( 'span', {}, __( 'Apply to', 'import-users-from-csv-with-meta' ) ), scope ),
			el( 'label', {}, el( 'span', {}, __( 'Column', 'import-users-from-csv-with-meta' ) ), target ),
			el( 'label', {}, el( 'span', {}, __( 'Operation', 'import-users-from-csv-with-meta' ) ), picker ),
			fields,
			el( 'p', { class: 'acui-sheet-hint' }, __( 'Nothing is saved yet: the new values appear in the table so you can check them first.', 'import-users-from-csv-with-meta' ) )
		), [
			{ label: __( 'Cancel', 'import-users-from-csv-with-meta' ), run: () => {} },
			{ label: __( 'Preview in the table', 'import-users-from-csv-with-meta' ), primary: true, run: () => {
				const column = columns.get( target.value );
				const chosen = operation();
				const settings = Object.fromEntries( Object.keys( controls ).map( ( name ) => [ name, controls[ name ].value ] ) );

				if ( ! chosen.valid( column, settings ) ) {
					toast( __( 'Enter a valid value.', 'import-users-from-csv-with-meta' ), 'error' );
					return false;
				}

				setTimeout( () => applyBulk( column, chosen, settings, scopeIds( scope.value, area ) ) );
			} },
		] );
	}

	async function applyBulk( column, operation, settings, ids ) {
		const progress = progressDialog( __( 'Loading users…', 'import-users-from-csv-with-meta' ) );

		try {
			await ensure( ids, progress.update );
		} catch ( error ) {
			failure( error );
			return;
		} finally {
			progress.close();
		}

		const edits = [];
		let skipped = 0;

		ids.forEach( ( id ) => {
			const next = isReadonly( id, column ) ? null : operation.compute( id, column, settings );

			if ( next === null || ( column.required && next === '' ) ) {
				skipped++;
			} else {
				edits.push( [ id, column.key, next ] );
			}
		} );

		const count = commit( edits, skipped );

		if ( count ) {
			/* translators: %d: number of cells */
			toast( sprintf( _n( '%d cell changed. Check it and save.', '%d cells changed. Check them and save.', count, 'import-users-from-csv-with-meta' ), count ) );
		} else if ( ! state.skipped ) {
			toast( __( 'No cell needed changes.', 'import-users-from-csv-with-meta' ) );
		}
	}

	async function steps( operation, token, fields, progress ) {
		let result;

		do {
			result = await request( 'step', { operation, token, ...fields } );
			progress.update( result.percentage, 100 );
			delete fields.restart;
		} while ( ! result.done );

		return result;
	}

	const formatSelect = () => el( 'select', { 'aria-label': __( 'Format', 'import-users-from-csv-with-meta' ) }, Object.entries( data.formats ).map( ( [ id, label ] ) => el( 'option', { value: id }, label ) ) );

	async function download( job, format ) {
		const progress = progressDialog( __( 'Preparing the file…', 'import-users-from-csv-with-meta' ) );

		try {
			const result = await steps( 'backup', job.token, { restart: 1 }, progress );

			window.location.href = result.download + '&format=' + encodeURIComponent( format );
		} finally {
			progress.close();
		}
	}

	const prepare = ( ids ) => api( 'prepare', { ids, filters: state.filters } );

	function formatHint() {
		return el( 'p', { class: 'acui-sheet-hint' }, __( 'The file has all the fields, roles and encrypted passwords of the users, so keep it private. CSV is the best format for a backup: in XLSX, values longer than 32,767 characters are cut, because Excel does not allow more.', 'import-users-from-csv-with-meta' ) );
	}

	function pendingHint() {
		return state.pending.size ? el( 'p', { class: 'acui-sheet-warning' }, __( 'You have changes without saving. They will not be in the file.', 'import-users-from-csv-with-meta' ) ) : null;
	}

	function downloadDialog() {
		const scope = scopeSelect();
		const format = formatSelect();

		dialog( __( 'Download users', 'import-users-from-csv-with-meta' ), el( 'div', { class: 'acui-sheet-form' },
			pendingHint(),
			el( 'label', {}, el( 'span', {}, __( 'Users', 'import-users-from-csv-with-meta' ) ), scope ),
			el( 'label', {}, el( 'span', {}, __( 'Format', 'import-users-from-csv-with-meta' ) ), format ),
			formatHint()
		), [
			{ label: __( 'Cancel', 'import-users-from-csv-with-meta' ), run: () => {} },
			{ label: __( 'Download', 'import-users-from-csv-with-meta' ), primary: true, run: () => {
				prepare( scopeIds( scope.value ) ).then( ( job ) => download( job, format.value ) ).catch( failure );
			} },
		] );
	}

	async function deleteDialog() {
		const ids = scopeIds( 'checked' );
		let job;

		try {
			job = await prepare( ids );
		} catch ( error ) {
			failure( error );
			return;
		}

		const left = ids.length - job.total;
		const number = el( 'input', { type: 'text', inputmode: 'numeric', autocomplete: 'off', class: 'small-text' } );
		const choice = ( id, text, checked ) => el( 'label', { class: 'acui-sheet-choice' }, el( 'input', { type: 'radio', name: 'acui_manage_content', value: id, checked } ), text );
		const copy = button( __( 'Download a copy', 'import-users-from-csv-with-meta' ), () => download( job, 'csv' ).then( () => number.focus() ).catch( failure ), { class: 'button-link' } );
		/* translators: %d: number of users */
		const text = data.multisite ? _n( 'Remove %d user from this site', 'Remove %d users from this site', job.total, 'import-users-from-csv-with-meta' ) : _n( 'Delete %d user', 'Delete %d users', job.total, 'import-users-from-csv-with-meta' );
		const title = sprintf( text, job.total );

		const run = async () => {
			const content = opened.node.querySelector( 'input[type="radio"]:checked' ).value;
			const confirm = number.value.trim();

			opened.close();

			const progress = progressDialog( __( 'Deleting users…', 'import-users-from-csv-with-meta' ) );

			try {
				const result = await steps( 'delete', job.token, { confirm, content }, progress );
				ids.forEach( ( id ) => state.pending.delete( id ) );
				state.undo = [];
				state.redo = [];
				toast( result.message, 'success' );
			} catch ( error ) {
				failure( error );
			}

			progress.close();
			loadIndex();
		};
		const remove = button( title, run, { class: 'button acui-sheet-danger', disabled: true } );

		number.addEventListener( 'input', () => {
			remove.disabled = number.value.trim() !== String( job.total );
		} );
		number.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Enter' && ! remove.disabled ) {
				event.preventDefault();
				run();
			}
		} );

		const opened = dialog( title, [
			/* translators: %d: number of users */
			left ? el( 'p', { class: 'acui-sheet-warning' }, sprintf( _n( '%d user no longer matches the filters and will not be deleted.', '%d users no longer match the filters and will not be deleted.', left, 'import-users-from-csv-with-meta' ), left ) ) : null,
			data.subscriptions ? el( 'p', { class: 'acui-sheet-warning' }, __( 'Deleting a customer can also cancel their subscriptions.', 'import-users-from-csv-with-meta' ) ) : null,
			choice( 'reassign', __( 'Keep their posts and other content, with me as the author', 'import-users-from-csv-with-meta' ), true ),
			choice( 'delete', __( 'Delete their posts and other content too', 'import-users-from-csv-with-meta' ), false ),
			/* translators: %s: number of users */
			el( 'label', { class: 'acui-sheet-choice' }, sprintf( __( 'Type %s to confirm:', 'import-users-from-csv-with-meta' ), job.total ), number ),
			el( 'p', { class: 'acui-sheet-hint' }, __( 'This cannot be undone. If you may need these users again, you can import them from a copy.', 'import-users-from-csv-with-meta' ), ' ', copy ),
		], [ { label: __( 'Cancel', 'import-users-from-csv-with-meta' ), run: () => {} } ] );

		opened.node.querySelector( 'footer' ).append( remove );
		number.focus();
	}

	function columnsDialog() {
		const chosen = new Set( state.layout.columns );
		const search = el( 'input', { type: 'search', placeholder: __( 'Search…', 'import-users-from-csv-with-meta' ), 'aria-label': __( 'Search…', 'import-users-from-csv-with-meta' ) } );
		const box = el( 'div', { class: 'acui-sheet-columns' } );
		const list = () => {
			const groups = new Map();
			const needle = search.value.trim().toLowerCase();

			columns.forEach( ( column ) => {
				if ( column.label.toLowerCase().includes( needle ) ) {
					groups.set( column.group, ( groups.get( column.group ) || [] ).concat( column ) );
				}
			} );
			box.replaceChildren( ...Array.from( groups, ( [ group, items ] ) => el( 'fieldset', {}, el( 'legend', {}, group ), items.map( ( column ) => el( 'label', {}, el( 'input', {
				type: 'checkbox',
				checked: chosen.has( column.key ),
				onchange: ( event ) => ( event.target.checked ? chosen.add( column.key ) : chosen.delete( column.key ) ),
			} ), column.label ) ) ) ) );
		};

		search.addEventListener( 'input', list );
		list();

		const choose = ( keys ) => {
			chosen.clear();
			keys.forEach( ( key ) => chosen.add( key ) );
			list();
		};
		const shortcuts = el( 'p', { class: 'acui-sheet-shortcuts' },
			button( __( 'Only the ones with data', 'import-users-from-csv-with-meta' ), () => choose( data.defaults ), { class: 'button-link' } ),
			button( __( 'All', 'import-users-from-csv-with-meta' ), () => choose( Array.from( columns.keys() ) ), { class: 'button-link' } ),
			button( __( 'None', 'import-users-from-csv-with-meta' ), () => choose( [] ), { class: 'button-link' } )
		);

		const actions = [
			{ label: __( 'Cancel', 'import-users-from-csv-with-meta' ), run: () => {} },
			{ label: __( 'Apply', 'import-users-from-csv-with-meta' ), primary: true, run: () => {
				if ( ! chosen.size ) {
					toast( __( 'Choose at least one column.', 'import-users-from-csv-with-meta' ), 'error' );
					return false;
				}

				state.layout.columns = state.layout.columns.filter( ( key ) => chosen.has( key ) ).concat( Array.from( columns.keys() ).filter( ( key ) => chosen.has( key ) && ! state.layout.columns.includes( key ) ) );
				saveLayout();
				redraw();
			} },
		];

		dialog( __( 'Columns', 'import-users-from-csv-with-meta' ), [ el( 'p', { class: 'acui-sheet-hint' }, __( 'Drag the headers of the table to change the order.', 'import-users-from-csv-with-meta' ) ), search, shortcuts, box ], actions, { wide: true } );
	}

	let layoutTimer = 0;

	function saveLayout() {
		clearTimeout( layoutTimer );
		layoutTimer = setTimeout( () => api( 'layout', { layout: state.layout } ).catch( () => {} ), 800 );
	}

	function drawBars() {
		const count = pendingCount();

		toolbar.replaceChildren(
			el( 'div', { class: 'acui-sheet-group' },
				/* translators: %d: number of cells */
				button( count ? sprintf( _n( 'Save %d change', 'Save %d changes', count, 'import-users-from-csv-with-meta' ), count ) : __( 'Save changes', 'import-users-from-csv-with-meta' ), save, { class: 'button button-primary', disabled: ! count || state.saving } ),
				count ? button( __( 'Discard', 'import-users-from-csv-with-meta' ), discard ) : null,
				iconButton( 'undo', __( 'Undo (Ctrl+Z)', 'import-users-from-csv-with-meta' ), undo, { disabled: ! state.undo.length } ),
				iconButton( 'redo', __( 'Redo (Ctrl+Y)', 'import-users-from-csv-with-meta' ), redo, { disabled: ! state.redo.length } )
			),
			el( 'div', { class: 'acui-sheet-group' },
				button( __( 'Bulk edit', 'import-users-from-csv-with-meta' ), bulkDialog, { disabled: ! state.list.length } ),
				button( __( 'Download', 'import-users-from-csv-with-meta' ), downloadDialog, { disabled: ! state.list.length } ),
				data.canDelete ? button( data.multisite ? __( 'Remove from this site', 'import-users-from-csv-with-meta' ) : __( 'Delete', 'import-users-from-csv-with-meta' ), deleteDialog, { class: 'button acui-sheet-danger', disabled: ! state.checked.size, title: state.checked.size ? '' : __( 'Tick the users you want to delete first', 'import-users-from-csv-with-meta' ) } ) : null
			),
			el( 'div', { class: 'acui-sheet-group acui-sheet-right' },
				button( __( 'Columns', 'import-users-from-csv-with-meta' ), columnsDialog ),
				iconButton( 'editor-help', __( 'Keyboard shortcuts', 'import-users-from-csv-with-meta' ), helpDialog )
			)
		);
		drawStatus();
	}

	function drawStatus() {
		const area = selection();
		const cells = ( area.bottom - area.top + 1 ) * ( area.right - area.left + 1 );
		/* translators: %d: number of users */
		const parts = [ sprintf( _n( '%d user', '%d users', state.index.length, 'import-users-from-csv-with-meta' ), state.index.length ) ];

		if ( state.checked.size ) {
			/* translators: %d: number of users */
			parts.push( sprintf( __( '%d ticked', 'import-users-from-csv-with-meta' ), state.checked.size ) );
		}

		if ( state.list.length && cells > 1 ) {
			/* translators: %d: number of cells */
			parts.push( sprintf( __( '%d cells selected', 'import-users-from-csv-with-meta' ), cells ) );
		}

		statusbar.replaceChildren( el( 'span', {}, parts.join( ' · ' ) ), el( 'span', {}, __( 'Double click a cell to edit it. Nothing is saved until you press "Save changes".', 'import-users-from-csv-with-meta' ) ) );
	}

	function helpDialog() {
		const keys = [
			[ 'Enter / F2', __( 'Edit the cell', 'import-users-from-csv-with-meta' ) ],
			[ 'Esc', __( 'Cancel the edit', 'import-users-from-csv-with-meta' ) ],
			[ 'Shift + ↑ ↓ ← →', __( 'Extend the selection', 'import-users-from-csv-with-meta' ) ],
			[ 'Ctrl + ↑ ↓ ← →', __( 'Go to the edge of the table', 'import-users-from-csv-with-meta' ) ],
			[ 'Ctrl + C / X / V', __( 'Copy, cut and paste, also from and to Excel or Google Sheets', 'import-users-from-csv-with-meta' ) ],
			[ 'Ctrl + D', __( 'Fill down with the first row of the selection', 'import-users-from-csv-with-meta' ) ],
			[ 'Delete', __( 'Empty the selected cells', 'import-users-from-csv-with-meta' ) ],
			[ 'Ctrl + Z / Y', __( 'Undo and redo', 'import-users-from-csv-with-meta' ) ],
			[ 'Ctrl + S', __( 'Save the changes', 'import-users-from-csv-with-meta' ) ],
		];

		dialog( __( 'Keyboard shortcuts', 'import-users-from-csv-with-meta' ), el( 'dl', { class: 'acui-sheet-keys' }, keys.map( ( [ key, text ] ) => [ el( 'dt', {}, el( 'kbd', {}, key ) ), el( 'dd', {}, text ) ] ) ), [] );
	}

	const clear = document.getElementById( 'acui_manage_clear' );
	const more = document.getElementById( 'acui_manage_more' );
	const panel = document.getElementById( 'acui_manage_more_filters' );
	let filterTimer = 0;

	function readFilters() {
		const filters = Object.fromEntries( Array.from( new FormData( form ) ).filter( ( [ name, text ] ) => text.trim() !== '' && ! ( name === 'meta_compare' && text === 'is' ) ) );

		if ( ! filters.meta_key ) {
			delete filters.meta_compare;
			delete filters.meta_value;
		}

		if ( JSON.stringify( filters ) === JSON.stringify( state.filters ) ) {
			return;
		}

		state.filters = filters;
		clear.hidden = ! Object.keys( filters ).length;
		loadIndex();
	}

	form.addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		readFilters();
	} );
	form.addEventListener( 'reset', () => setTimeout( readFilters ) );
	form.addEventListener( 'input', ( event ) => {
		if ( event.target.name ) {
			clearTimeout( filterTimer );
			filterTimer = setTimeout( readFilters, event.target.type === 'text' || event.target.type === 'search' ? 500 : 50 );
		}
	} );
	more.addEventListener( 'click', () => {
		panel.hidden = ! panel.hidden;
		more.setAttribute( 'aria-expanded', String( ! panel.hidden ) );
		fit();
	} );
	document.getElementById( 'acui_manage_keys' ).append( ...data.columns.filter( ( column ) => column.key.startsWith( 'meta:' ) ).map( ( column ) => el( 'option', { value: column.key.slice( 5 ) } ) ) );

	const recorder = document.getElementById( 'acui_record_last_login' );

	if ( recorder ) {
		recorder.addEventListener( 'change', () => request( 'record_login', { enabled: recorder.checked ? 'yes' : 'no' } ).then( () => toast( __( 'Settings saved.', 'import-users-from-csv-with-meta' ), 'success' ) ).catch( failure ) );
	}

	window.addEventListener( 'beforeunload', ( event ) => {
		if ( state.pending.size ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );

	form.reset();
	refresh();
	fit();
	loadIndex();
}() );
