const connection = document.querySelector("[data-connection-status]");
let playbackTimer;
let playbackInFlight;

function showConnection(state, labels) {
    if (connection.dataset.connectionStatus !== state) {
        connection.dataset.connectionStatus = state;
        connection.querySelector("[data-connection-label]").textContent = labels[state];
    }
}

document.addEventListener("error", ({ target }) => {
    if (target instanceof Element && target.matches(".artwork img, .favorite-cover img")) target.hidden = true;
}, true);
const initialArt = document.querySelector(".artwork img");
if (initialArt?.complete && !initialArt.naturalWidth) initialArt.hidden = true;

const artworkDialog = document.querySelector("[data-artwork-dialog]");
document.addEventListener("click", ({ target }) => {
    if (target.closest("[data-show-artwork]")) {
        const source = document.querySelector(".artwork img")?.getAttribute("src");
        if (source) {
            artworkDialog.querySelector("img").src = source;
            artworkDialog.showModal();
            artworkDialog.requestFullscreen?.().catch(() => {
                // The dialog already covers the viewport when browser fullscreen is unavailable.
            });
        }
    } else if (target.closest("[data-artwork-dialog]")) {
        artworkDialog.close();
    }
});
artworkDialog.addEventListener("close", () => {
    if (document.fullscreenElement === artworkDialog) void document.exitFullscreen();
});
let artworkWasFullscreen = false;
document.addEventListener("fullscreenchange", () => {
    const fullscreen = document.fullscreenElement === artworkDialog;
    if (artworkWasFullscreen && !fullscreen && artworkDialog.open) artworkDialog.close();
    artworkWasFullscreen = fullscreen;
});

function formatTime(milliseconds) {
    const seconds = Math.floor(milliseconds / 1000);
    return Math.floor(seconds / 60) + ":" + String(seconds % 60).padStart(2, "0");
}

let progressForm;
let playbackSample;
function updateProgress(selected, item) {
    progressForm = selected.querySelector("[data-seek]");
    playbackSample = { ...item, time: performance.now() };
    const slider = progressForm.elements.position;
    progressForm.elements.trackKey.value = item?.trackKey ?? "";
    if (!progressForm.hasAttribute("data-scrubbing")) {
        progressForm.hidden = !(item?.duration > 0 && item?.position != null);
        slider.disabled = progressForm.hidden || !item?.actions?.canSeek;
        if (!progressForm.hidden) {
            slider.max = item.duration - 1;
            progressForm.querySelector("[data-track-duration]").textContent = formatTime(item.duration);
        }
    }
    for (const form of selected.querySelectorAll("[data-play-mode]")) {
        const enabled = !!item?.modes?.[form.dataset.playMode];
        const button = form.querySelector("button");
        form.elements.enabled.value = enabled ? "0" : "1";
        button.setAttribute("aria-pressed", String(enabled));
        button.disabled = !item?.actions?.[form.dataset.capability];
    }
    drawProgress();
}

function drawProgress() {
    if (!progressForm?.isConnected || progressForm.hidden || progressForm.hasAttribute("aria-busy")
        || progressForm.hasAttribute("data-scrubbing") || playbackSample.position == null) return;
    const slider = progressForm.elements.position;
    if (slider.matches(":active")) return;
    const elapsed = playbackSample.state === "playing" ? performance.now() - playbackSample.time : 0;
    const position = Math.min(Number(slider.max), Math.max(0, Math.round(playbackSample.position + elapsed)));
    slider.value = position;
    progressForm.querySelector("output").value = formatTime(position);
}

document.addEventListener("input", ({ target }) => {
    if (target.matches("[data-seek] input[type=range]")) {
        target.form.querySelector("output").value = formatTime(Number(target.value));
    }
});
const initialPlayback = document.querySelector("[data-seek]");
if (initialPlayback) updateProgress(initialPlayback.closest("[data-selected-group]"), JSON.parse(initialPlayback.dataset.trackStatus));
setInterval(drawProgress, 500);

function updatePlayback(force = false) {
    clearTimeout(playbackTimer);
    if (playbackInFlight) return playbackInFlight;

    playbackInFlight = readPlayback(force).finally(() => {
        playbackInFlight = undefined;
        playbackTimer = setTimeout(updatePlayback, 8000);
    });
    return playbackInFlight;
}

async function refreshPlaybackAfterCommand() {
    if (playbackInFlight) await playbackInFlight;
    return updatePlayback(true);
}

async function readPlayback(force) {
    const dashboard = document.querySelector("[data-playback-url]");
    if (!dashboard) return false;
    if (force || !document.hidden) {
        const selected = dashboard.querySelector("[data-selected-group]");
        const artwork = selected?.querySelector(".artwork img");
        const labels = JSON.parse(dashboard.dataset.playbackLabels);
        const connectionLabels = JSON.parse(dashboard.dataset.connectionLabels);
        try {
            const response = await fetch(dashboard.dataset.playbackUrl, { signal: AbortSignal.timeout(20000) });
            if (response.status === 401) {
                showConnection("expired", connectionLabels);
                return false;
            }
            if (response.ok) {
                const items = await response.json();
                showConnection("connected", connectionLabels);
                for (const room of dashboard.querySelectorAll("[data-room]")) {
                    const item = items[room.dataset.room];
                    const state = item?.state ?? "idle";
                    const icon = room.querySelector(".playback-icon");
                    const title = room.querySelector(".room-track");
                    icon.dataset.state = state;
                    icon.setAttribute("aria-label", labels[state]);
                    icon.hidden = state === "idle";
                    title.textContent = item?.title ?? "";
                    title.hidden = !item?.title;
                }

                if (selected) {
                    const item = items[selected.dataset.selectedGroup];
                    for (const button of selected.querySelectorAll("[data-transport-state]")) {
                        button.setAttribute("aria-pressed", String(item?.state === button.dataset.transportState));
                    }
                    updateProgress(selected, item);
                    selected.querySelector("[data-track-title]").textContent = item?.title || dashboard.dataset.emptyTrack;
                    selected.querySelector("[data-track-artist]").textContent = item?.artist ?? "";
                    const upNext = selected.querySelector("[data-up-next]");
                    upNext.querySelector("[data-next-title]").textContent = item?.next?.title || upNext.dataset.emptyNext;
                    upNext.querySelector("[data-next-artist]").textContent = item?.next?.artist ?? "";
                    if (!item?.artwork) {
                        artwork.removeAttribute("src");
                        artwork.hidden = true;
                    } else if (artwork.getAttribute("src") !== item.artwork) {
                        artwork.src = item.artwork;
                        artwork.hidden = false;
                    }
                    selected.querySelector("[data-show-artwork]").disabled = !item?.artwork;
                    if (artworkDialog.open) {
                        if (!item?.artwork) artworkDialog.close();
                        else if (artworkDialog.querySelector("img").getAttribute("src") !== item.artwork) {
                            artworkDialog.querySelector("img").src = item.artwork;
                        }
                    }
                }
                return true;
            } else {
                showConnection("unavailable", connectionLabels);
            }
        } catch {
            showConnection("unavailable", connectionLabels);
        }
    }
    return false;
}

playbackTimer = setTimeout(updatePlayback, 8000);
