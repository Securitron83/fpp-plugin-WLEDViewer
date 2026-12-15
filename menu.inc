<?php
// Adds "WLED Viewer" under the Status/Control menu.
if ($menu == 'status') {
	printf("<li><a href='plugin.php?plugin=%s&page=wled.php'>WLED Viewer</a></li>\n", $plugin);
}
?>
