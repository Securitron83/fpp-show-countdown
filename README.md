# Show Countdown (FPP plugin)

Puts a countdown on a matrix (any FPP **Pixel Overlay model**) while your show is waiting:

* **Before a show:** `Next show starts at 06:00:00 PM` (or `Next show / Tomorrow 6:00 PM` for a later day)
* **Between songs:** `Next song in 0:42`, shown during a **Pause** item in the playlist

**Sequence data always takes precedence.** The text is cleared:

* whenever any sequence is playing, whether or not that sequence uses the countdown model
* while an FSEQ effect (for example a background sequence) is running. This is on by default and can be turned off.
* a configurable number of seconds (default **2**) before the next song or show starts

Works on **FPP 9.x and 10.x**. It uses only FPP's HTTP API: status, schedule, running effects, and overlay text and state.

## Install

FPP → **Content Setup → Plugin Manager**. Paste this into *Retrieve Plugin Info*:

```
https://raw.githubusercontent.com/Securitron83/fpp-show-countdown/main/pluginInfo.json
```

Then press **Install**. On FPP 10.5 and later, review and accept the privacy disclosure.

No fppd restart is needed: the installer starts the background script right away.

## Set up

**Content Setup → Show Countdown**

| Setting | What it does |
|---|---|
| Countdown enabled | Master switch. |
| Overlay FPP | Leave blank to draw on this FPP. Enter another player's IP to draw on a model defined on that FPP, for example a matrix driven by a remote. |
| Overlay model | Choose from the Pixel Overlay models on that FPP. Upload models from xLights (FPP Connect → *Models*) or create them under *Pixel Overlay Models*. |
| Overlay mode | *Enabled* draws solid text on black. The transparent modes let underlying data show through black pixels. |
| Font / size / colour / anti-alias | The fonts list comes from the FPP. |
| Messages | Use `\|` for a new line. Tokens: `{countdown}` `{mm:ss}` `{hh:mm:ss}` `{minutes}` `{seconds}` `{time}` `{day}` `{date}` `{playlist}`. |
| `{time}` format | `06:00:00 PM`, `6:00 PM`, `18:00:00` or `18:00`. |
| Clear before start | Seconds before the next song or show at which the text is removed. Default 2. |
| Only when show is within | Hide the "next show" text until the show is this many hours away. 0 means always show it. |
| Count these playlists as shows | Comma-separated playlist names. Leave blank to count any scheduled *Start Playlist*. |
| Stay dark while an FSEQ effect is running | Treats background FSEQ effects as sequence data. |
| Also count down during audio-only items | Counts down during media-only playlist items too. |

The page shows live what the plugin is doing ("show", "song", "dark" and why). The **Show test text** button checks placement and font size.

## Notes

* "Next song in" needs a known gap: add **Pause** items between songs. When songs play back to back, nothing is shown during the show. That is intended, because sequence data wins.
* The text is drawn centred and redrawn once a second. Long messages on small matrices need a smaller font or a `|` line break.
* On a show that uses multisync, run the plugin on the **player** (it reads the player's schedule). If the matrix is driven by a remote, set *Overlay FPP* to that remote.
* Log: `logs/plugin-fpp-show-countdown.log`. Status JSON: `GET /api/plugin/fpp-show-countdown/status`.

## License

[GPL-3.0](LICENSE)
