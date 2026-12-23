( function () {
	var form = document.getElementById( 'webbame-mcr-apply' );
	var all = document.getElementById( 'webbame-mcr-all' );
	if ( ! form || ! all ) {
		return;
	}

	var items = form.querySelectorAll( '.webbame-mcr-item' );
	all.addEventListener( 'change', function () {
		items.forEach( function ( box ) { box.checked = all.checked; } );
	} );
	form.addEventListener( 'submit', function ( event ) {
		var count = form.querySelectorAll( '.webbame-mcr-item:checked' ).length;
		if ( ! count || ! confirm( 'Apply the changes to ' + count + ' selected media item(s)?' ) ) {
			event.preventDefault();
		}
	} );
}() );
