<?php
// WLED Viewer: shows WLED's own web page inside FPP through FPP's /proxy/<ip>/.
// The browser only ever talks to FPP, so this works remotely (e.g. over Tailscale)
// even though the WLED controller is only reachable on FPP's local network.
$pluginName = 'fpp-plugin-WLEDViewer';
?>
<style>
	.wledBar { display:flex; flex-wrap:wrap; gap:.5em; align-items:center; margin-bottom:.5em; }
	#wledFrame { width:100%; height:calc(100vh - 230px); min-height:500px; border:1px solid #888; border-radius:6px; background:#111; }
	#wledFound { display:none; margin-bottom:.75em; }
	#wledFound table { width:100%; }
	#wledFound td, #wledFound th { padding:.25em .5em; vertical-align:middle; }
	.wledYes { color:#2a2; font-weight:bold; }
	.wledNo { color:#888; }
	.wledOff { color:#c33; }
</style>

<div class="wledBar">
	<label for="wledSelect"><b>WLED device:</b></label>
	<select id="wledSelect" class="form-select" style="width:auto"></select>
	<button class="buttons btn-outline-danger" onclick="wledRemove()">Remove</button>
	<a id="wledFull" class="buttons" href="#">Full page</a>
	<button class="buttons" onclick="wledToggleFound()">Find devices from Outputs&hellip;</button>
	<span style="margin-left:1em">Add by IP:</span>
	<input id="wledIP" class="form-control" style="width:12em" placeholder="192.168.1.50">
	<input id="wledName" class="form-control" style="width:12em" placeholder="Name (optional)">
	<button class="buttons btn-success" onclick="wledAddTyped()">Add</button>
	<span id="wledMsg" style="margin-left:.5em"></span>
</div>

<div id="wledFound" class="backdrop">
	<div class="wledBar">
		<b>Found on this FPP</b>
		<span class="wledNo">(Channel Outputs and devices FPP has discovered on the network)</span>
		<label style="margin-left:1em"><input type="checkbox" id="wledShowAll" onchange="wledRenderFound()"> Show non-WLED outputs too</label>
		<button class="buttons" onclick="wledDiscover()">Refresh</button>
		<button class="buttons btn-success" onclick="wledAddAllFound()">Add all WLED</button>
	</div>
	<table class="fppSelectableRowTable">
		<thead><tr><th>Name</th><th>IP</th><th>From</th><th>WLED?</th><th></th></tr></thead>
		<tbody id="wledFoundBody"><tr><td colspan="5">Searching&hellip;</td></tr></tbody>
	</table>
</div>

<iframe id="wledFrame" src="about:blank"></iframe>

<script>
var wledPlugin = '<?php echo $pluginName; ?>';
var wledDevices = [];   // saved list: [{ip, name}]
var wledFoundList = []; // last discovery result

function wledMsg(t, bad) { $('#wledMsg').text(t).css('color', bad ? 'red' : 'green'); }
function wledEsc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
function wledCleanName(n) { return String(n || '').replace(/[|,"\\]/g, ' ').trim(); }

function wledSave() {
	return $.ajax({ url: '/api/plugin/' + wledPlugin + '/settings/devices', type: 'POST',
		contentType: 'text/plain',
		// Stored as "ip|name,ip|name" so FPP's settings file keeps it intact.
		data: wledDevices.map(function (d) { return d.ip + '|' + d.name; }).join(',') });
}

function wledShow(ip) {
	var url = ip ? '/proxy/' + ip + '/' : 'about:blank';
	$('#wledFrame').attr('src', url);
	$('#wledFull').attr('href', ip ? url : '#');
	if (ip) localStorage.setItem('wledViewerLast', ip);
}

function wledFill(selectIp) {
	var s = $('#wledSelect').empty();
	wledDevices.forEach(function (d) {
		s.append($('<option>').val(d.ip).text(d.name ? d.name + ' (' + d.ip + ')' : d.ip));
	});
	if (!wledDevices.length) s.append($('<option>').val('').text('- add a device -'));
	if (selectIp && wledDevices.some(function (d) { return d.ip === selectIp; })) s.val(selectIp);
	wledShow(s.val());
}

// Register ip with FPP's proxy (no-op if already there) and add it to our list.
// Returns a promise.
function wledAdd(ip, name, quiet) {
	name = wledCleanName(name);
	return $.ajax({ url: '/api/proxies/' + encodeURIComponent(ip), type: 'POST',
		data: { Description: name || 'WLED' } })
	.then(function () {
		var d = wledDevices.find(function (x) { return x.ip === ip; });
		if (!d) wledDevices.push({ ip: ip, name: name });
		else if (!d.name && name) d.name = name;
		return wledSave();
	})
	.done(function () { if (!quiet) { wledMsg('Added ' + ip); wledFill(ip); wledRenderFound(); } })
	.fail(function (x) { wledMsg('Could not add ' + ip + ': ' + (x.responseText || x.statusText), true); });
}

function wledAddTyped() {
	var ip = $('#wledIP').val().trim();
	if (!/^[A-Za-z0-9.\-]+$/.test(ip)) { wledMsg('Enter an IP address like 192.168.1.50', true); return; }
	wledAdd(ip, $('#wledName').val()).done(function () { $('#wledIP,#wledName').val(''); });
}

function wledRemove() {
	var ip = $('#wledSelect').val();
	if (!ip || !confirm('Remove ' + ip + ' from WLED Viewer?')) return;
	wledDevices = wledDevices.filter(function (d) { return d.ip !== ip; });
	// Left in FPP's proxy list on purpose (other things may use it);
	// remove it under Status/Control > Proxy Settings if you want.
	wledSave().done(function () { wledMsg('Removed ' + ip); wledFill(); wledRenderFound(); });
}

// ---- Discovery from Channel Outputs + FPP's network discovery ----

function wledToggleFound() {
	var f = $('#wledFound');
	if (f.is(':visible')) { f.hide(); return; }
	f.show();
	wledDiscover();
}

function wledDiscover() {
	$('#wledFoundBody').html('<tr><td colspan="5">Checking outputs and asking each device&hellip; (a few seconds)</td></tr>');
	$.get('/api/plugin/' + wledPlugin + '/discover')
	.done(function (r) { wledFoundList = (r && r.devices) || []; wledRenderFound(); })
	.fail(function (x) {
		$('#wledFoundBody').html('<tr><td colspan="5" class="wledOff">Search failed: ' + wledEsc(x.responseText || x.statusText) + '</td></tr>');
	});
}

function wledRenderFound() {
	var all = $('#wledShowAll').is(':checked');
	var rows = wledFoundList.filter(function (d) { return all || d.isWLED; });
	var body = $('#wledFoundBody').empty();
	if (!rows.length) {
		var hidden = wledFoundList.length - rows.length;
		body.append('<tr><td colspan="5">No WLED devices found in your outputs.' +
			(hidden ? ' ' + hidden + ' other output IP(s) hidden; tick "Show non-WLED outputs too" to see them.' : '') +
			' You can still add one by IP above.</td></tr>');
		return;
	}
	rows.forEach(function (d) {
		var from = [];
		if (d.inOutputs) from.push('Outputs' + (d.output ? ' (' + wledEsc(d.output) + ')' : ''));
		if (d.discovered) from.push('Discovered');
		var w = d.isWLED ? '<span class="wledYes">Yes' + (d.version ? ' ' + wledEsc(d.version) : '') + '</span>'
			: (d.online ? '<span class="wledNo">No (other device)</span>' : '<span class="wledOff">No answer</span>');
		var saved = wledDevices.some(function (x) { return x.ip === d.ip; });
		var btn = saved
			? '<button class="buttons" data-ip="' + wledEsc(d.ip) + '" onclick="wledOpen(this)">View</button>'
			: '<button class="buttons btn-success" data-ip="' + wledEsc(d.ip) + '" onclick="wledAddFound(this)">Add &amp; view</button>';
		body.append('<tr><td>' + wledEsc(d.name || d.output || '') + '</td><td>' + wledEsc(d.ip) + '</td><td>' +
			from.join(', ') + '</td><td>' + w + '</td><td>' + btn + '</td></tr>');
	});
}

function wledFoundByIp(ip) { return wledFoundList.find(function (d) { return d.ip === ip; }) || { ip: ip }; }

function wledOpen(btn) { var ip = $(btn).data('ip'); wledFill(ip); }

function wledAddFound(btn) {
	var d = wledFoundByIp($(btn).data('ip'));
	wledAdd(d.ip, d.name || d.output);
}

function wledAddAllFound() {
	var todo = wledFoundList.filter(function (d) {
		return d.isWLED && !wledDevices.some(function (x) { return x.ip === d.ip; });
	});
	if (!todo.length) { wledMsg('Every WLED found is already added'); return; }
	// One at a time, so each save sees the previous one.
	var chain = $.Deferred().resolve().promise();
	todo.forEach(function (d) { chain = chain.then(function () { return wledAdd(d.ip, d.name || d.output, true); }); });
	chain.done(function () { wledMsg('Added ' + todo.length + ' WLED device(s)'); wledFill(todo[0].ip); wledRenderFound(); });
}

$(function () {
	$('#wledSelect').on('change', function () { wledShow($(this).val()); });
	$.get('/api/plugin/' + wledPlugin + '/settings/devices').always(function (r) {
		var raw = (r && typeof r.devices === 'string') ? r.devices : '';
		wledDevices = raw ? raw.split(',').map(function (x) {
			var p = x.split('|'); return { ip: p[0], name: p[1] || '' };
		}).filter(function (d) { return d.ip; }) : [];
		wledFill(localStorage.getItem('wledViewerLast'));
		// First visit with nothing saved: open the search straight away.
		if (!wledDevices.length) wledToggleFound();
	});
});
</script>
