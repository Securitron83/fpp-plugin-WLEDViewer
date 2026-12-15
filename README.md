# WLED Viewer (FPP plugin)

Shows a WLED controller's web interface inside FPP (Status/Control > WLED Viewer),
in the page, not a new window. Your browser only talks to FPP, and FPP's built-in
proxy (`/proxy/<ip>/`) passes everything on to WLED on the local network. So it works
anywhere you can reach FPP, such as over Tailscale.

## Install
1. Copy this folder to the FPP device as `/home/fpp/media/plugins/fpp-plugin-WLEDViewer`
   (WinSCP or File Manager, or `scp -r fpp-plugin-WLEDViewer fpp@<fpp-ip>:/home/fpp/media/plugins/`).
2. Refresh the FPP web page. "WLED Viewer" shows under **Status/Control**.

## Use
**From your outputs:** the first time you open the page, it searches automatically. Later, click
**Find devices from Outputs…**. The plugin lists:
- every IP in Input/Output Setup → **Channel Outputs** (E1.31 / ArtNet / DDP), and
- any WLED that FPP has discovered on the network (the MultiSync page),

then asks each one whether it's WLED (and which version). Click **Add & view** on one, or
**Add all WLED** to add them all. Tick **Show non-WLED outputs too** to also list
controllers like Falcon or ESPixelStick. Their web pages work through the same proxy.

**By IP:** type the WLED device's local IP (e.g. 192.168.1.50) and a name, then click **Add**.
The plugin adds that IP to FPP's proxy list for you and shows WLED below. Add as many
devices as you want and switch between them with the dropdown. **Full page** opens the
same proxied page in the current tab, which is handy on a phone.

Tip: give the WLED device a DHCP reservation on the router so its IP never changes.

## Requirements
- FPP 7 or newer (FPP's proxy feature).
- WLED 0.14 or newer is best (older versions don't handle being opened under a sub-path).
