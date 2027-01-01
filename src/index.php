<?php
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/uploads.php';
require_once __DIR__ . '/lib/drinks.php';

$eventId = $_GET['event'] ?? '';
// The bare domain is for organizers: send them to the dashboard (login if needed).
// Guests always arrive with ?event=… from the QR code.
if ($eventId === '') {
    header("Location: admin.php");
    exit;
}
$eventName = getEventOrDie($conn, $eventId);

// load event settings: drink mode, strip location data from photos, date photos by capture time
$stmt2 = $conn->prepare("SELECT setting_show_bar, setting_show_pegel, setting_strip_location, setting_use_capture_time FROM events WHERE uuid = ?");
$stmt2->bind_param("s", $eventId);
$stmt2->execute();
$row = $stmt2->get_result()->fetch_assoc();
$showBar = isset($row['setting_show_bar']) ? boolval($row['setting_show_bar']) : true;
$showPegel = $showBar && !empty($row['setting_show_pegel']);
$stripLocation = !empty($row['setting_strip_location']);
$useCaptureTime = !empty($row['setting_use_capture_time']);

$prefilledName = "";
if (isLoggedIn()) {
    $prefilledName = $_SESSION['username'] ?? '';
}

$stmt = $conn->prepare("SELECT id, name, image_path, volume_ml, abv FROM drinks WHERE event_uuid = ? AND deleted_at IS NULL ORDER BY id");
$stmt->bind_param("s", $eventId);
$stmt->execute();
$drinks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$flash = getFlashMessage();
if ($flash) {
    $msg = $flash['text'];
    $msgClass = $flash['type'];
} else {
    $msg = "";
    $msgClass = "";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // The multi-photo upload sends one photo per request and expects JSON.
    $wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

    if (empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        // Request exceeded post_max_size: PHP dropped the whole body.
        $result = uploadResult(false, 413, "Das Bild ist zu groß.");
    } else {
        $result = handleGuestUpload($conn, $eventId, $_FILES['image'] ?? [], $_POST, $stripLocation, $useCaptureTime);
    }

    if ($wantsJson) {
        http_response_code($result['status']);
        header('Content-Type: application/json');
        echo json_encode(['ok' => $result['ok'], 'message' => $result['message']]);
        exit;
    }

    if ($result['ok']) {
        setFlashMessage($result['message'], "success");
        header("Location: index.php?event=" . urlencode($eventId));
        exit;
    }
    if ($result['status'] === 403) {
        http_response_code(403);
        die(e($result['message']));
    }
    $msg = $result['message'];
    $msgClass = "error";
}

$pageTitle = $eventName;
require __DIR__ . '/lib/header.php';
?>

<?php
require_once __DIR__ . '/lib/guest_nav.php';
renderGuestCommon($eventId);
?>

<style>
    .g-topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        min-height: 36px;
    }

    .name-pill {
        display: flex;
        align-items: center;
        gap: 8px;
        max-width: 60%;
        height: 36px;
        padding: 0 12px 0 4px;
        border: 0;
        border-radius: 18px;
        background: var(--card-bg);
        color: #fff;
        font-size: 0.9375rem;
        font-weight: 500;
        cursor: pointer;
    }

    .name-pill .avatar {
        width: 28px;
        height: 28px;
        flex-shrink: 0;
        border-radius: 14px;
        background: var(--primary);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.8125rem;
        font-weight: 700;
    }

    .name-pill .txt {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .name-card {
        margin-top: 12px;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .view {
        margin-top: 8px;
    }

    .actions {
        margin-top: 22px;
    }

    #status-card {
        display: block;
    }

    #status-card.hidden {
        display: none;
    }

    .status-card .badge-icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        background: rgba(48, 209, 88, 0.16);
        color: var(--success);
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .reactions {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
        margin-top: 12px;
    }

    .quick-btn {
        height: 56px;
        border: 0;
        border-radius: 14px;
        background: var(--g-fill);
        font-size: 1.625rem;
        cursor: pointer;
    }

    #emoji-form {
        display: flex;
        gap: 8px;
        margin-top: 10px;
    }

    #emoji-form .g-field {
        flex: 1;
        text-align: center;
        font-size: 1.25rem;
    }

    .send-btn {
        width: 64px;
        flex-shrink: 0;
        border: 0;
        border-radius: 10px;
        background: var(--primary);
        color: #fff;
        font-size: 0.9375rem;
        font-weight: 600;
        cursor: pointer;
    }

    #reaction-sent {
        color: var(--success);
        font-size: 0.8125rem;
        font-weight: 600;
    }

    #upload-box {
        margin-top: 14px;
    }

    .upload-progress {
        height: 6px;
        background: var(--g-fill);
        border-radius: 3px;
        overflow: hidden;
        margin-top: 8px;
    }

    #upload-bar {
        height: 100%;
        width: 0;
        background: var(--success);
        transition: width 0.2s;
    }

    #upload-errors {
        color: #ff8a80;
        font-size: 0.875rem;
        padding-left: 20px;
    }

    .uploading .upload-label {
        pointer-events: none;
        opacity: 0.5;
    }

    .drink-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
        margin-top: 18px;
    }

    .drink-card {
        position: relative;
        height: 104px;
        padding: 14px;
        box-sizing: border-box;
        overflow: hidden;
        border: 0;
        border-radius: 18px;
        background: var(--card-bg);
        color: #fff;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        align-items: flex-start;
        text-align: left;
        cursor: pointer;
    }

    .drink-card .g-icon {
        color: var(--g-tint);
    }

    .drink-card img {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
        filter: brightness(0.55);
    }

    .drink-card .label {
        position: relative;
        display: flex;
        flex-direction: column;
        gap: 1px;
        margin-top: auto;
    }

    .drink-card .label b {
        font-size: 1.0625rem;
        font-weight: 600;
    }

    .drink-card .label small {
        font-size: 0.8125rem;
        color: var(--g-label2);
    }

    .drink-card img + .label small {
        color: rgba(255, 255, 255, 0.8);
    }

    .containers {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 6px;
    }

    .containers button {
        min-height: 52px;
        border: 0;
        border-radius: 12px;
        background: var(--g-fill);
        color: #fff;
        font-size: 0.75rem;
        line-height: 1.2;
        cursor: pointer;
    }

    .containers button b {
        display: block;
        font-size: 1rem;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }

    .containers button.active {
        background: #fff;
        color: #000;
    }

    .sheet-actions {
        display: flex;
        gap: 10px;
        align-items: stretch;
    }

    .sheet-actions .g-btn-primary {
        flex: 1;
    }

    /* The photo is the default; checking in without one is the small way out on the side. */
    .skip-photo {
        width: 68px;
        flex-shrink: 0;
        border: 0;
        border-radius: 16px;
        background: var(--g-fill);
        color: rgba(235, 235, 245, 0.8);
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.2;
        cursor: pointer;
    }
</style>

<div class="container">
    <?php echo renderMessage($msg, $msgClass); ?>

    <div class="g-topbar">
        <span class="g-eyebrow" id="eyebrow">Live auf der Leinwand</span>
        <button type="button" class="name-pill press hidden" id="name-pill" aria-label="Namen ändern">
            <span class="avatar" id="name-initial" aria-hidden="true"></span><span class="txt" id="name-pill-text"></span>
        </button>
    </div>

    <div class="g-card name-card hidden" id="name-card">
        <label for="uploader-name" class="g-section-label" id="name-label">Dein Name</label>
        <input type="text" id="uploader-name" class="g-field" placeholder="Dein Name (optional)" maxlength="100" autocomplete="name"
            value="<?php echo e($prefilledName); ?>">
        <?php if ($showPegel): ?>
            <button type="button" class="g-btn-text" id="link-open" style="align-self:flex-start; font-size:0.9375rem; padding:4px 0;">Schon dabei? Mit Code weitermachen</button>
            <form id="link-form" class="hidden" style="display:flex; gap:8px;">
                <input type="text" id="link-code" class="g-field" placeholder="Code, z. B. ABCD-EFGH" aria-label="Code vom anderen Gerät"
                    autocomplete="one-time-code" autocapitalize="characters" maxlength="12" style="flex:1; text-transform:uppercase;">
                <button type="submit" class="send-btn press" style="width:auto; padding:0 14px;">Weiter</button>
            </form>
            <p class="g-foot hidden" id="link-help" style="margin:0;">Den Code findest du auf deinem anderen Gerät unter „Pegel“ → „Für die Berechnung“. Danach zählst du hier als dieselbe Person.</p>
        <?php endif; ?>
    </div>

    <div id="view-main" class="view">
        <h1 class="g-title"><?php echo e($eventName); ?></h1>
        <p class="g-lead">Deine Fotos erscheinen sofort auf der Leinwand.</p>

        <div class="g-stack actions">
            <form method="post" enctype="multipart/form-data" id="form-cam">
                <input type="hidden" name="uploader" class="hidden-uploader">
                <input type="hidden" name="device_uuid" class="hidden-device-id">
                <label for="inp-cam" class="g-btn g-btn-primary press upload-label"><?php echo guestIcon('camera', 22); ?><span>Foto aufnehmen</span></label>
                <input id="inp-cam" type="file" name="image" accept="image/*" capture="environment" class="hidden"
                    onchange="submitForm('form-cam', this)">
            </form>

            <form method="post" enctype="multipart/form-data" id="form-gal">
                <input type="hidden" name="uploader" class="hidden-uploader">
                <input type="hidden" name="device_uuid" class="hidden-device-id">
                <label for="inp-gal" class="g-btn g-btn-tinted press upload-label"><?php echo guestIcon('photos', 20); ?>Aus Mediathek wählen</label>
                <input id="inp-gal" type="file" name="image" accept="image/*" multiple class="hidden"
                    onchange="uploadPhotos(this)">
            </form>
            <p class="g-foot" style="text-align:center; margin:0;">Du kannst mehrere Fotos auf einmal auswählen.</p>
        </div>

        <div id="upload-box" class="g-card hidden" aria-live="polite">
            <div id="upload-status" class="msg"></div>
            <div class="upload-progress"><div id="upload-bar"></div></div>
            <ul id="upload-errors"></ul>
            <button type="button" id="upload-retry" class="g-btn g-btn-tinted hidden" onclick="retryFailed()">Fehlgeschlagene erneut hochladen</button>
        </div>

        <?php if ($showPegel): ?>
            <a href="pegel.php?event=<?php echo e(urlencode($eventId)); ?>#pegel" class="g-list g-section press hidden" id="status-card">
                <span class="g-row status-card">
                    <span class="badge-icon"><?php echo guestIcon('gauge', 22); ?></span>
                    <span class="main"><span class="title" id="status-title"></span><span class="sub" id="status-sub"></span></span>
                    <span class="chev"><?php echo guestIcon('chevron', 14); ?></span>
                </span>
            </a>
        <?php endif; ?>

        <div class="g-card g-section">
            <div class="g-label-row" style="margin:0">
                <span style="font-size:1.0625rem; font-weight:600;">Reaktion schicken</span>
                <span id="reaction-sent" class="hidden">Ist auf der Leinwand</span>
            </div>
            <div class="reactions">
                <button type="button" class="quick-btn press" onclick="sendReaction('❤️')">❤️</button>
                <button type="button" class="quick-btn press" onclick="sendReaction('🔥')">🔥</button>
                <button type="button" class="quick-btn press" onclick="sendReaction('🍻')">🍻</button>
            </div>
            <form id="emoji-form" onsubmit="handleCustomEmoji(event)">
                <input type="text" id="emoji-input" class="g-field" placeholder="Eigenes Emoji" aria-label="Eigenes Emoji" maxlength="5" autocomplete="off">
                <button type="submit" class="send-btn press">Senden</button>
            </form>
        </div>
    </div>

    <?php if ($showBar): ?>
        <div id="view-bar" class="view hidden">
            <h1 class="g-title">Was trinkst du?</h1>
            <p class="g-lead">Antippen, Menge wählen, einchecken – auch für deine Runde.</p>

            <?php if ($drinks): ?>
                <div class="drink-grid">
                    <?php foreach ($drinks as $d): ?>
                        <?php
                        $ml = $d['volume_ml'] !== null ? (int) $d['volume_ml'] : null;
                        $abv = $d['abv'] !== null ? (float) $d['abv'] : null;
                        ?>
                        <button type="button" class="drink-card press" aria-label="<?php echo e($d['name']); ?> einchecken" data-id="<?php echo (int) $d['id']; ?>" data-name="<?php echo e($d['name']); ?>"
                            data-ml="<?php echo $ml ?? 500; ?>" data-abv="<?php echo e($abv ?? 5); ?>" onclick="openCheckin(this.dataset)">
                            <?php if ($d['image_path']): ?>
                                <img src="<?php echo e($d['image_path']); ?>" alt="">
                            <?php else: ?>
                                <?php echo guestIcon(drinkIconName($ml, $abv), 26); ?>
                            <?php endif; ?>
                            <span class="label"><b><?php echo e($d['name']); ?></b>
                                <?php if ($ml !== null && $abv !== null): ?>
                                    <small><?php echo $ml; ?> ml · <?php echo e(str_replace('.', ',', (string) $abv)); ?> %</small>
                                <?php endif; ?>
                            </span>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="g-lead">Für dieses Event wurde noch keine Getränkekarte angelegt.</p>
            <?php endif; ?>
        </div>

        <div id="checkin-sheet" class="g-sheet-backdrop hidden">
            <div class="g-sheet" role="dialog" aria-modal="true" aria-labelledby="ci-title">
                <div class="g-sheet-drag">
                <div class="g-grip"></div>
                <div class="g-sheet-head">
                    <div>
                        <h2 id="ci-title">Getränk</h2>
                        <div class="g-foot" id="ci-grams" style="font-size:0.9375rem; margin-top:2px;"></div>
                    </div>
                    <button type="button" class="g-close press" aria-label="Schließen" onclick="closeCheckin()"><?php echo guestIcon('close', 14); ?></button>
                </div>
                </div>

                <div>
                    <div class="g-label-row">
                        <label class="g-section-label" for="ci-ml">Menge</label>
                        <output id="ci-ml-out" for="ci-ml"></output>
                    </div>
                    <div class="containers" id="ci-containers">
                        <?php foreach (DRINK_CONTAINERS as [$label, $ml]): ?>
                            <button type="button" class="press" data-ml="<?php echo (int) $ml; ?>"><b><?php echo e($ml >= 1000 ? str_replace('.', ',', (string) ($ml / 1000)) . ' l' : (string) $ml); ?></b><?php echo e($label); ?></button>
                        <?php endforeach; ?>
                    </div>
                    <input type="range" class="g-range" id="ci-ml" min="10" max="1500" step="10">
                </div>

                <div>
                    <div class="g-label-row">
                        <span class="g-section-label" id="ci-abv-label">Alkoholgehalt</span>
                        <span class="g-foot">in 0,1-Schritten</span>
                    </div>
                    <div class="g-stepper" role="group" aria-labelledby="ci-abv-label">
                        <button type="button" class="step-btn press" data-step="-0.1" aria-label="0,1 % weniger"><?php echo guestIcon('minus', 18); ?></button>
                        <output id="ci-abv-out" aria-live="polite"></output>
                        <button type="button" class="step-btn press" data-step="0.1" aria-label="0,1 % mehr"><?php echo guestIcon('plus', 18); ?></button>
                    </div>
                    <input type="hidden" id="ci-abv">
                </div>

                <!-- Rounds need "Mein Pegel", where recipients can remove them again. -->
                <div id="ci-for"<?php echo $showPegel ? '' : ' hidden'; ?>>
                    <div class="g-label-row">
                        <span class="g-section-label">Für wen?</span>
                        <span class="g-foot" id="ci-round-hint">Mehrere = Runde</span>
                    </div>
                    <div class="g-chips" id="ci-people">
                        <button type="button" class="g-chip selected" data-self="1">Ich</button>
                    </div>
                </div>

                <div class="sheet-actions">
                    <button type="button" class="g-btn g-btn-primary press" id="ci-photo-btn" onclick="document.getElementById('ci-photo').click()"><?php echo guestIcon('camera', 22); ?>Foto &amp; einchecken</button>
                    <button type="button" class="skip-photo press" id="ci-submit" onclick="submitCheckin()">Ohne<br>Foto</button>
                </div>
                <input type="file" id="ci-photo" accept="image/*" capture="environment" class="hidden" onchange="submitCheckin(this.files[0])">
            </div>
        </div>
    <?php endif; ?>
</div>

<?php renderGuestTabs($eventId, $showBar, $showPegel); ?>

<script>
    const deviceId = Guest.deviceId();
    document.querySelectorAll('.hidden-device-id').forEach(el => el.value = deviceId);

    const nameInput = document.getElementById('uploader-name');
    const nameCard = document.getElementById('name-card');
    const namePill = document.getElementById('name-pill');
    if (nameInput.value.trim() === "") {
        const storedName = localStorage.getItem('party_user');
        if (storedName) nameInput.value = storedName;
    } else {
        localStorage.setItem('party_user', nameInput.value);
    }

    // With a name the field folds into a small pill at the top; tapping it opens the field again.
    function showName(editing) {
        const name = nameInput.value.trim();
        nameCard.classList.toggle('hidden', !editing && name !== '');
        namePill.classList.toggle('hidden', name === '' || editing);
        document.getElementById('name-pill-text').textContent = name;
        document.getElementById('name-initial').textContent = name.charAt(0).toUpperCase();
    }
    showName(false);

    nameInput.addEventListener('input', () => {
        localStorage.setItem('party_user', nameInput.value);
        nameInput.classList.remove('invalid');
    });
    nameInput.addEventListener('change', () => {
        // Don't fold the field here: 'change' fires when the guest taps something else, and moving the
        // page under their finger would make that tap miss. It folds on Enter and on the next visit.
        // The device keeps its person: a new name renames it everywhere (ranking, rounds) right away.
        if (<?php echo json_encode($showPegel); ?> && nameInput.value.trim() !== '') {
            Guest.api('profile', { name: nameInput.value.trim() }).catch(() => {});
        }
    });

    const linkOpen = document.getElementById('link-open');
    if (linkOpen) {
        linkOpen.addEventListener('click', () => {
            linkOpen.classList.add('hidden');
            document.getElementById('link-form').classList.remove('hidden');
            document.getElementById('link-help').classList.remove('hidden');
            document.getElementById('link-code').focus();
        });
        document.getElementById('link-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await Guest.linkDevice(document.getElementById('link-code').value);
                Guest.toast(res.name ? `Willkommen zurück, ${res.name}!` : 'Verknüpft!');
                setTimeout(() => location.reload(), 900);
            } catch (err) {
                Guest.toast(err.message, true);
            }
        });
    }
    nameInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            nameInput.blur();
            showName(false);
        }
    });
    namePill.addEventListener('click', () => {
        showName(true);
        nameInput.focus();
        nameInput.select();
    });

    function submitForm(formId, inputEl) {
        if (inputEl.files.length === 0) return;

        const form = document.getElementById(formId);
        form.querySelector('.hidden-uploader').value = nameInput.value;

        const label = form.querySelector('label');
        label.innerText = "⏳ Wird hochgeladen...";
        label.style.opacity = "0.7";

        form.submit();
    }

    // Multi-photo upload: one request per photo, sequentially, with progress.
    const MAX_PHOTOS_PER_SELECTION = 30;
    const UPLOAD_URL = 'index.php?event=' + encodeURIComponent(<?php echo json_encode($eventId); ?>);
    let failedFiles = [];
    let uploading = false;

    function uploadOne(file, onProgress) {
        return new Promise((resolve) => {
            const data = new FormData();
            data.append('image', file);
            data.append('uploader', nameInput.value);
            data.append('device_uuid', deviceId);

            const xhr = new XMLHttpRequest();
            xhr.open('POST', UPLOAD_URL);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.upload.onprogress = (e) => {
                if (e.lengthComputable) onProgress(e.loaded / e.total);
            };
            xhr.onload = () => {
                let body = null;
                try {
                    body = JSON.parse(xhr.responseText);
                } catch (e) {}
                const fallback = xhr.status === 413 ? 'Das Bild ist zu groß.' : 'Upload fehlgeschlagen.';
                resolve({
                    ok: xhr.status === 200 && !!body && body.ok === true,
                    status: xhr.status,
                    message: (body && body.message) || fallback
                });
            };
            xhr.onerror = () => resolve({ ok: false, status: 0, message: 'Keine Verbindung – bitte erneut versuchen.' });
            xhr.send(data);
        });
    }

    function uploadPhotos(input) {
        let files = Array.from(input.files);
        input.value = '';
        if (files.length === 0 || uploading) return;

        const skipped = Math.max(0, files.length - MAX_PHOTOS_PER_SELECTION);
        runUploads(files.slice(0, MAX_PHOTOS_PER_SELECTION), skipped);
    }

    function retryFailed() {
        runUploads(failedFiles.slice(), 0);
    }

    async function runUploads(files, skipped) {
        const box = document.getElementById('upload-box');
        const status = document.getElementById('upload-status');
        const bar = document.getElementById('upload-bar');
        const errors = document.getElementById('upload-errors');
        const retry = document.getElementById('upload-retry');

        document.querySelectorAll('.container > .msg').forEach((el) => el.remove());
        box.classList.remove('hidden');
        retry.classList.add('hidden');
        errors.replaceChildren();
        status.className = 'msg';
        bar.style.width = '0';
        failedFiles = [];
        uploading = true;
        document.body.classList.add('uploading');

        let done = 0;
        let ok = 0;
        let blocked = false;
        for (const file of files) {
            status.textContent = `⏳ Foto ${done + 1} von ${files.length} wird hochgeladen…`;
            const result = await uploadOne(file, (p) => {
                bar.style.width = ((done + p) / files.length * 100) + '%';
            });
            done++;
            bar.style.width = (done / files.length * 100) + '%';

            if (result.ok) {
                ok++;
                continue;
            }
            if (result.status === 403) {
                // device is blocked: no point in trying the rest
                blocked = true;
                status.textContent = result.message;
                break;
            }
            failedFiles.push(file);
            const li = document.createElement('li');
            li.textContent = `${file.name}: ${result.message}`;
            errors.appendChild(li);
        }

        uploading = false;
        document.body.classList.remove('uploading');
        if (blocked) {
            status.className = 'msg error';
            return;
        }

        let text;
        if (failedFiles.length === 0) {
            text = ok === 1 ? 'Bild ist auf der Leinwand! 🥳' : `${ok} Bilder sind auf der Leinwand! 🥳`;
        } else {
            text = `${ok} von ${files.length} Bildern hochgeladen, ${failedFiles.length} fehlgeschlagen.`;
            retry.classList.remove('hidden');
        }
        if (skipped > 0) {
            text += ` ${skipped} weitere wurden nicht hochgeladen (max. ${MAX_PHOTOS_PER_SELECTION} pro Auswahl).`;
        }
        status.textContent = text;
        status.className = failedFiles.length === 0 && skipped === 0 ? 'msg success' : 'msg error';
    }

    window.addEventListener('beforeunload', (e) => {
        if (uploading) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // --- Views: photos / drink check-in (switched via #foto / #drink) ---
    function showView() {
        const bar = document.getElementById('view-bar');
        if (!bar) return;
        const drink = location.hash === '#drink';
        document.getElementById('view-main').classList.toggle('hidden', drink);
        bar.classList.toggle('hidden', !drink);
        nameInput.placeholder = drink ? "Dein Name (für Ranking & Pegel nötig)" : "Dein Name (optional)";
        document.getElementById('eyebrow').textContent = drink ? document.querySelector('#view-main .g-title').textContent : 'Live auf der Leinwand';
        Guest.setTab(drink ? 'drink' : 'foto');
        window.scrollTo(0, 0);
    }
    window.addEventListener('hashchange', showView);
    showView();

    // --- Check-in sheet ---
    const ci = {
        drink: null,
        ml: document.getElementById('ci-ml'),
        abv: document.getElementById('ci-abv'),
        guestsLoaded: false,
        busy: false
    };

    function formatMl(ml) {
        return ml >= 1000 ? (ml / 1000).toLocaleString('de-DE') + ' l' : ml + ' ml';
    }

    function updateCheckinLabels() {
        const ml = Number(ci.ml.value);
        const abv = Number(ci.abv.value);
        document.getElementById('ci-ml-out').textContent = formatMl(ml);
        document.getElementById('ci-abv-out').textContent = abv.toLocaleString('de-DE', { minimumFractionDigits: 1 }) + ' %';
        const grams = ml * abv / 100 * 0.789;
        document.getElementById('ci-grams').textContent = grams > 0 ? `≈ ${grams.toLocaleString('de-DE', { maximumFractionDigits: 1 })} g reiner Alkohol` : 'alkoholfrei';
        document.querySelectorAll('#ci-containers button').forEach((b) => b.classList.toggle('active', Number(b.dataset.ml) === ml));
        const count = document.querySelectorAll('#ci-people button.selected').length;
        document.getElementById('ci-round-hint').textContent = count > 1 ? `Runde für ${count}` : 'Mehrere = Runde';
    }

    function openCheckin(drink) {
        if (!ensureName()) return;
        ci.drink = drink;
        document.getElementById('ci-title').textContent = drink.name;
        ci.ml.value = drink.ml;
        ci.abv.value = drink.abv;
        updateCheckinLabels();
        checkinSheet.open();
        loadGuests();
    }

    const checkinSheet = Guest.sheet(document.getElementById('checkin-sheet'));

    function closeCheckin() {
        checkinSheet.close();
    }

    function ensureName() {
        if (nameInput.value.trim() !== '') return true;
        Guest.toast('Wer trinkt? Bitte gib oben deinen Namen ein!', true);
        showName(true);
        nameInput.classList.add('invalid');
        nameInput.focus();
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return false;
    }

    async function loadGuests() {
        if (ci.guestsLoaded || !<?php echo json_encode($showPegel); ?>) return;
        try {
            const data = await Guest.api('guests');
            const box = document.getElementById('ci-people');
            data.guests.forEach((g) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'g-chip';
                b.dataset.ref = g.ref;
                b.textContent = g.name;
                box.appendChild(b);
            });
            ci.guestsLoaded = true;
        } catch (e) {}
    }

    if (ci.ml) {
        ci.ml.addEventListener('input', updateCheckinLabels);
        ci.abv.addEventListener('input', updateCheckinLabels);
        document.getElementById('ci-containers').addEventListener('click', (e) => {
            const b = e.target.closest('button');
            if (!b) return;
            ci.ml.value = b.dataset.ml;
            updateCheckinLabels();
        });
        document.querySelectorAll('.step-btn').forEach((b) => Guest.holdRepeat(b, () => {
            const next = Math.round((Number(ci.abv.value) + Number(b.dataset.step)) * 10) / 10;
            ci.abv.value = Math.min(80, Math.max(0, next)).toFixed(1);
            updateCheckinLabels();
        }));
        document.getElementById('ci-people').addEventListener('click', (e) => {
            const b = e.target.closest('button');
            if (b) b.classList.toggle('selected');
            updateCheckinLabels();
        });
    }

    async function submitCheckin(photo) {
        if (ci.busy || !ensureName()) return;
        const chips = [...document.querySelectorAll('#ci-people button.selected')];
        const self = chips.some((b) => b.dataset.self);
        const round = chips.filter((b) => b.dataset.ref).map((b) => b.dataset.ref);
        if (!self && round.length === 0) {
            Guest.toast('Für wen ist das Getränk? Wähle mindestens eine Person.', true);
            return;
        }

        const data = new FormData();
        data.append('name', nameInput.value.trim());
        if (photo) data.append('image', photo);
        ci.busy = true;
        const submit = document.getElementById(photo ? 'ci-photo-btn' : 'ci-submit');
        const label = submit.innerHTML;
        submit.textContent = '⏳';
        try {
            const res = await Guest.api('checkin', {
                drink_id: ci.drink.id,
                volume_ml: ci.ml.value,
                abv: ci.abv.value,
                self: self ? '1' : '0',
                round
            }, data);
            closeCheckin();
            Guest.haptic();
            Guest.toast(res.message);
        } catch (e) {
            Guest.toast(e.message, true);
        } finally {
            ci.busy = false;
            submit.innerHTML = label;
            document.getElementById('ci-photo').value = '';
        }
    }

    function sendReaction(emoji) {
        const sent = document.getElementById('reaction-sent');
        sent.classList.remove('hidden');
        clearTimeout(sendReaction.timer);
        sendReaction.timer = setTimeout(() => sent.classList.add('hidden'), 1800);
        const formData = new FormData();
        formData.append('emoji', emoji);
        fetch('reaction_api.php?action=send&event=' + encodeURIComponent(<?php echo json_encode($eventId); ?>), {
            method: 'POST',
            body: formData
        });
    }

    // Short status on the start page: current estimate and place, links to "Mein Pegel".
    async function loadStatus() {
        const card = document.getElementById('status-card');
        if (!card) return;
        try {
            const s = await Guest.api('state');
            // the server knows this device's name even if this browser forgot it
            if (!nameInput.value.trim() && s.profile.name) {
                nameInput.value = s.profile.name;
                Guest.setName(s.profile.name);
                showName(false);
            }
            if (!s.stats.count) return;
            document.getElementById('status-title').textContent = 'Jetzt ' + Guest.formatBac(s.bac.current);
            const people = s.board.people.length;
            document.getElementById('status-sub').textContent = `${s.stats.count} ${s.stats.count === 1 ? 'Getränk' : 'Getränke'}` + (s.stats.rank ? ` · Platz ${s.stats.rank} von ${people}` : '');
            card.classList.remove('hidden');
        } catch (e) {}
    }
    loadStatus();

    function handleCustomEmoji(e) {
        e.preventDefault();
        const input = document.getElementById('emoji-input');
        const val = input.value.trim();
        if (val) {
            sendReaction(val);
            input.value = "";
            input.focus();
        }
    }
</script>
</body>

</html>