<?php
// API for WLED Viewer.
// GET /api/plugin/fpp-plugin-WLEDViewer/discover
//   Lists the network outputs in FPP's Channel Outputs (E1.31 / ArtNet / DDP)
//   plus devices FPP's MultiSync discovery found, and checks each one by asking
//   it for /json/info, so the page can tell which are WLED.

function getEndpointsfpppluginWLEDViewer()
{
	return array(
		array('method' => 'GET', 'endpoint' => 'discover', 'callback' => 'fpppluginWLEDViewerDiscover'),
	);
}

// Only plain unicast IPv4 addresses or hostnames: no multicast, no broadcast.
function fpppluginWLEDViewerUsable($host)
{
	$host = trim($host);
	if ($host === '') return false;
	if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
		$o = array_map('intval', explode('.', $host));
		if ($o[0] >= 224 || $o[0] == 0 || $o[0] == 127 || $o[3] == 255) return false;
		return true;
	}
	return preg_match('/^[A-Za-z0-9][A-Za-z0-9.\-]*$/', $host) === 1;
}

function fpppluginWLEDViewerDiscover()
{
	global $settings;
	$found = array();   // host => info

	// 1. Network outputs from Input/Output Setup > Channel Outputs.
	$file = isset($settings['universeOutputs']) ? $settings['universeOutputs'] : '/home/fpp/media/config/co-universes.json';
	$co = @json_decode(@file_get_contents($file), true);
	if (is_array($co) && isset($co['channelOutputs'])) {
		foreach ($co['channelOutputs'] as $out) {
			if (!isset($out['universes']) || !is_array($out['universes'])) continue;
			foreach ($out['universes'] as $u) {
				$a = isset($u['address']) ? trim($u['address']) : '';
				if (!fpppluginWLEDViewerUsable($a)) continue;
				if (!isset($found[$a])) {
					$found[$a] = array('ip' => $a, 'name' => '', 'output' => '', 'inOutputs' => true,
						'discovered' => false, 'isWLED' => false, 'version' => '', 'online' => false);
				}
				$d = isset($u['description']) ? trim($u['description']) : '';
				if ($d !== '' && $found[$a]['output'] === '') $found[$a]['output'] = $d;
			}
		}
	}

	// 2. Devices FPP's discovery has seen (FPP, Falcon, WLED, ...); keep the WLED ones.
	$ctx = stream_context_create(array('http' => array('timeout' => 3)));
	$ms = @json_decode(@file_get_contents('http://127.0.0.1:32322/fppd/multiSyncSystems', false, $ctx), true);
	if (is_array($ms) && isset($ms['systems'])) {
		foreach ($ms['systems'] as $s) {
			$a = isset($s['address']) ? $s['address'] : '';
			$isW = (isset($s['typeId']) && intval($s['typeId']) == 0xFB) ||
				(isset($s['type']) && stripos($s['type'], 'WLED') !== false);
			if (!$isW || !fpppluginWLEDViewerUsable($a)) continue;
			if (!isset($found[$a])) {
				$found[$a] = array('ip' => $a, 'name' => '', 'output' => '', 'inOutputs' => false,
					'discovered' => true, 'isWLED' => true, 'version' => '', 'online' => false);
			}
			$found[$a]['discovered'] = true;
			$found[$a]['isWLED'] = true;
			if (!empty($s['hostname'])) $found[$a]['name'] = $s['hostname'];
		}
	}

	// 3. Ask each device for WLED's /json/info, all at once, with a short timeout.
	$mh = curl_multi_init();
	$handles = array();
	foreach ($found as $a => $info) {
		$ch = curl_init('http://' . $a . '/json/info');
		curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2,
			CURLOPT_TIMEOUT => 3, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => ''));
		curl_multi_add_handle($mh, $ch);
		$handles[$a] = $ch;
	}
	do {
		$status = curl_multi_exec($mh, $running);
		if ($running) curl_multi_select($mh, 0.2);
	} while ($running && $status == CURLM_OK);
	foreach ($handles as $a => $ch) {
		$body = curl_multi_getcontent($ch);
		$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		if ($code > 0) $found[$a]['online'] = true;
		$j = ($code == 200) ? @json_decode($body, true) : null;
		if (is_array($j) && isset($j['ver']) && (isset($j['leds']) || (isset($j['brand']) && $j['brand'] == 'WLED'))) {
			$found[$a]['isWLED'] = true;
			$found[$a]['version'] = $j['ver'];
			if (!empty($j['name'])) $found[$a]['name'] = $j['name'];
		}
		curl_multi_remove_handle($mh, $ch);
		curl_close($ch);
	}
	curl_multi_close($mh);

	$list = array_values($found);
	usort($list, function ($x, $y) {
		if ($x['isWLED'] != $y['isWLED']) return $x['isWLED'] ? -1 : 1;
		return strnatcmp($x['ip'], $y['ip']);
	});
	return json(array('status' => 'OK', 'devices' => $list));
}
?>
