# WLED Viewer for FPP

View and control your WLED controllers **inside the FPP web interface**, in the page, not a new window.
It works from anywhere you can reach FPP, even when you can't reach the WLED devices themselves.

## Why

If you manage a show remotely (for example over Tailscale, or a VPN to one FPP), you can reach FPP
but not the WLED controllers sitting on the same local network. This plugin uses FPP's built-in proxy:
your browser only talks to FPP, and FPP passes the WLED page through from the local network.

```
Your browser  ──(Tailscale / VPN / LAN)──>  FPP  ──(show network)──>  WLED
                                            /proxy/<wled-ip>/
```

No changes are needed on the WLED devices, and nothing extra runs on FPP.

## Features

- **Full WLED interface inside FPP**, under **Status/Control → WLED Viewer**, including live updates.
- **Finds your WLED devices automatically** from:
  - the IPs in **Input/Output Setup → Channel Outputs** (E1.31 / ArtNet / DDP), and
  - WLED devices FPP has discovered on the network (the ones on the MultiSync page).
  FPP checks each IP to tell which ones are WLED, and shows each one's name and WLED version.
- **Add by IP** for anything the search doesn't find.
- **Several devices**, with a dropdown to switch between them. Your list is saved on FPP.
- **Full page** button to open the proxied WLED page in its own tab, handy on a phone.
- **Show non-WLED outputs too** option, to open other controllers' web pages (Falcon,
  ESPixelStick, etc.) the same way.

## Install

In FPP, go to **Content Setup → Plugin Manager**, paste this URL into the box at the bottom,
click **Retrieve Plugin Info**, then **Install**:

```
https://raw.githubusercontent.com/Securitron83/fpp-plugin-WLEDViewer/main/pluginInfo.json
```

FPP will offer updates when new versions are pushed here.

<details>
<summary>Manual install</summary>

Copy this repository's files to `/home/fpp/media/plugins/fpp-plugin-WLEDViewer/` on the FPP device
(for example with `git clone` on the FPP, WinSCP, or `scp`), then refresh the FPP web page.
</details>

## Use

1. Open **Status/Control → WLED Viewer**.
2. The first time, it searches automatically. Later, click **Find devices from Outputs…**.
3. Click **Add & view** next to a device, or **Add all WLED** to add every one found.
4. Or type an IP (and an optional name) under **Add by IP** and click **Add**.
5. Pick a device from the **WLED device** dropdown to show it.

Adding a device also adds its IP to FPP's proxy list (**Status/Control → Proxy Settings**).
**Remove** takes a device off this plugin's list but leaves it in FPP's proxy list, in case
something else uses it. You can remove it there yourself.

## Requirements

- **FPP 7 or newer** (for the built-in proxy).
- **WLED 0.14 or newer** recommended. Older versions don't load correctly through a proxy path.

## Troubleshooting

| Problem | Fix |
| --- | --- |
| A WLED device isn't in the search results | Outputs set to **multicast** don't name a device. Add it by IP instead. Also make sure it's powered and on the same network as FPP. |
| "No answer" next to a device | FPP couldn't reach that IP. Check its power, Wi-Fi, and that the IP hasn't changed. |
| A saved device stopped loading | Its IP probably changed. Give each WLED a **DHCP reservation** on the router so its IP stays fixed. |
| WLED page loads but looks broken | Update WLED to 0.14 or newer. |

## How it works

- `wled.php` is the page. It shows the selected device in an embedded frame at `/proxy/<ip>/`,
  and registers IPs with FPP's proxy through `POST /api/proxies/<ip>`.
- `api.php` adds `GET /api/plugin/fpp-plugin-WLEDViewer/discover`. It reads FPP's Channel
  Outputs and FPP's list of discovered devices, then asks each IP for WLED's `/json/info`
  to confirm which ones are WLED.
- The saved device list is stored as a plugin setting in FPP's config folder.

## Privacy

Runs on your FPP only. Nothing is sent outside your network. The only change it makes to FPP
is adding the IPs you choose to FPP's proxy list.

## License

[GPL-3.0](LICENSE)
