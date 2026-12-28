document.addEventListener("input", ({ target }) => {
    if (target.matches('[data-volume-action] input[type="range"]')) {
        target.form.querySelector("output").value = target.value;
    }
});

const stripObserver = new ResizeObserver((entries) => {
    for (const { target } of entries) updateArrows(target);
});

function updateArrows(strip) {
    const controls = strip.closest(".slider-controls");
    const previous = controls.querySelector('[data-scroll="-1"]');
    const next = controls.querySelector('[data-scroll="1"]');
    const maximum = strip.scrollWidth - strip.clientWidth;
    previous.hidden = next.hidden = maximum <= 1;
    previous.disabled = strip.scrollLeft <= 1;
    next.disabled = strip.scrollLeft >= maximum - 1;
}

function setupStrips() {
    stripObserver.disconnect();
    for (const strip of document.querySelectorAll(".slide-strip")) {
        stripObserver.observe(strip);
        updateArrows(strip);
    }
}

document.addEventListener("scroll", ({ target }) => {
    if (target instanceof Element && target.matches(".slide-strip")) updateArrows(target);
}, true);

document.addEventListener("click", ({ target }) => {
    const button = target.closest("[data-scroll]");
    if (!button) return;
    const controls = button.closest(".slider-controls");
    const strip = controls.querySelector(".slide-strip");
    strip.scrollBy({
        left: Number(button.dataset.scroll) * strip.clientWidth * 0.75,
        behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "instant" : "smooth",
    });
});

setupStrips();

let commandPending = false;
let volumeTimer;
const pendingVolumes = new Map();
let pendingSeek;
let seekGesture;

document.addEventListener("pointerdown", ({ target }) => {
    if (!target.matches("[data-seek] input[type=range]")) return;
    const form = target.form;
    seekGesture = { form, trackKey: form.elements.trackKey.value };
    form.dataset.scrubbing = "";
});

for (const event of ["pointerup", "pointercancel"]) {
    document.addEventListener(event, () => {
        const gesture = seekGesture;
        if (!gesture) return;
        setTimeout(() => {
            if (seekGesture === gesture) {
                delete gesture.form.dataset.scrubbing;
                seekGesture = undefined;
            }
        }, 0);
    });
}

document.addEventListener("change", ({ target }) => {
    if (target.matches("[data-seek] input[type=range]")) {
        const form = target.form;
        const data = new FormData(form);
        data.set("operation", "seek");
        if (seekGesture?.form === form) {
            data.set("trackKey", seekGesture.trackKey);
        }
        pendingSeek = { form, data };
        sendPendingSeek();
        return;
    }
    if (!target.matches('input[type="range"]') || !target.form?.dataset.volumeAction) return;
    pendingVolumes.set(target.id, target.value);
    clearTimeout(volumeTimer);
    volumeTimer = setTimeout(sendPendingVolume, 150);
});

function sendPendingSeek() {
    if (commandPending || !pendingSeek) return;
    const { form, data } = pendingSeek;
    pendingSeek = undefined;
    if (form.isConnected) {
        void sendCommand(form, data);
    }
}

function sendPendingVolume() {
    clearTimeout(volumeTimer);
    volumeTimer = undefined;
    if (commandPending) return;

    for (const [id, value] of pendingVolumes) {
        pendingVolumes.delete(id);
        const slider = document.getElementById(id);
        if (!slider || slider.disabled || slider.defaultValue === value) continue;

        const form = slider.form;
        const data = new FormData(form);
        data.set("operation", form.dataset.volumeAction);
        data.set("volume", value);
        void sendCommand(form, data);
        break;
    }
}

document.addEventListener("submit", (event) => {
    const form = event.target;
    const button = event.submitter;
    if (!form.matches("[data-sonos-command]") || !button) return;
    event.preventDefault();
    if (commandPending) return;

    void sendCommand(form, new FormData(form, button), button);
});

function syncMixer(main, page, sentForm, sentData) {
    const operation = sentData.get("operation");
    const sentVolume = operation === sentForm.dataset.volumeAction ? sentData.get("volume") : null;
    for (const input of main.querySelectorAll("[data-volume-action] input[type=range]")) {
        const confirmed = page.getElementById(input.id);
        if (!confirmed) continue;

        const form = input.form;
        const keepValue = !confirmed.disabled && (
            pendingVolumes.has(input.id) ||
            (input.value !== input.defaultValue && (form !== sentForm || input.value !== sentVolume))
        );
        const currentValue = input.value;
        input.defaultValue = confirmed.defaultValue;
        input.value = keepValue ? currentValue : confirmed.value;
        input.disabled = confirmed.disabled;
        form.querySelector("output").value = keepValue ? currentValue : confirmed.form.querySelector("output").value;

        const mute = form.elements.muted;
        if (mute) {
            mute.value = confirmed.form.elements.muted.value;
            const button = form.querySelector('[value="roomMute"]');
            const updated = confirmed.form.querySelector('[value="roomMute"]');
            button.innerHTML = updated.innerHTML;
            button.setAttribute("aria-label", updated.getAttribute("aria-label"));
            button.title = updated.title;
            button.disabled = updated.disabled;
        }
    }
}

async function sendCommand(form, data, button) {
    const main = form.closest("main");
    const alert = main.querySelector("[data-command-alert]");
    const status = main.querySelector("[data-command-status]");
    const operation = data.get("operation");
    let accepted = false;
    commandPending = true;
    alert.hidden = true;
    form.setAttribute("aria-busy", "true");
    main.dataset.commandPending = "";
    status.textContent = main.dataset.working;
    if (button) {
        button.dataset.loading = "";
        button.setAttribute("aria-disabled", "true");
    }

    try {
        const response = await fetch(form.action, {
            method: "POST",
            headers: { Accept: "application/json" },
            body: new URLSearchParams(data),
            signal: AbortSignal.timeout(25000),
        });
        const result = await response.json();
        if (!response.ok) {
            alert.textContent = result.error || main.dataset.commandError;
            alert.hidden = false;
            if (operation === "seek") void refreshPlaybackAfterCommand();
            return;
        }
        accepted = true;
        if (["group", "roomVolume", "roomMute", "hideFavorite", "showFavorite"].includes(operation)) {
            const refreshed = await fetch(result.location, { signal: AbortSignal.timeout(25000) });
            if (!refreshed.ok) throw new Error();
            const page = new DOMParser().parseFromString(await refreshed.text(), "text/html");
            if (!page.querySelector("[data-playback-url]")) throw new Error();

            if (operation === "group") {
                main.replaceWith(page.querySelector("main"));
                history.replaceState(null, "", result.location);
                setupStrips();
                document.querySelector('[aria-current="page"][data-room]')?.focus({ preventScroll: true });
            } else if (operation === "hideFavorite" || operation === "showFavorite") {
                const panel = main.querySelector("[data-favorites-panel]");
                const replacement = page.querySelector("[data-favorites-panel]");
                if (!panel || !replacement) throw new Error();
                if (operation === "showFavorite") {
                    const hidden = replacement.querySelector("[data-hidden-favorites]");
                    if (hidden) hidden.open = true;
                }
                panel.replaceWith(replacement);
                setupStrips();
            } else {
                syncMixer(main, page, form, data);
            }
        } else if (!(await refreshPlaybackAfterCommand())) {
            throw new Error();
        }
    } catch {
        alert.textContent = accepted ? main.dataset.updateError : main.dataset.commandError;
        alert.hidden = false;
    } finally {
        form.removeAttribute("aria-busy");
        delete main.dataset.commandPending;
        status.textContent = "";
        if (button) {
            delete button.dataset.loading;
            button.removeAttribute("aria-disabled");
        }
        commandPending = false;
        sendPendingSeek();
        if (volumeTimer === undefined) sendPendingVolume();
    }
}
