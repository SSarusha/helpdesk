(function (global) {
    'use strict';

    const MAX_IMAGE_DIMENSION = 6000;
    const MAX_IMAGE_PIXELS = 12000000;
    let dialog = null;
    let video = null;
    let preview = null;
    let message = null;
    let captureButton = null;
    let retakeButton = null;
    let confirmButton = null;
    let chooseFileButton = null;
    let currentInput = null;
    let currentStream = null;
    let capturedFile = null;
    let previewUrl = null;
    let requestId = 0;

    function stopStream() {
        if (!currentStream) return;
        currentStream.getTracks().forEach((track) => track.stop());
        currentStream = null;
        if (video) video.srcObject = null;
    }

    function resetDialog() {
        requestId += 1;
        stopStream();
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        capturedFile = null;
        currentInput = null;
        if (video) video.hidden = true;
        if (preview) preview.hidden = true;
        if (captureButton) captureButton.hidden = true;
        if (retakeButton) retakeButton.hidden = true;
        if (confirmButton) confirmButton.hidden = true;
        if (chooseFileButton) chooseFileButton.hidden = true;
        if (message) message.textContent = '';
    }

    function ensureDialog() {
        if (dialog) return;

        document.body.insertAdjacentHTML('beforeend', `
            <dialog class="app-dialog camera-capture-dialog" id="file-camera-dialog" aria-labelledby="file-camera-title">
                <div class="dialog-content">
                    <div class="dialog-header">
                        <h2 id="file-camera-title">Take a photo</h2>
                        <p class="dialog-sub">Capture an image, review it, then add it to the upload.</p>
                    </div>
                    <div class="dialog-body">
                        <video class="camera-capture-preview" id="file-camera-video" autoplay muted playsinline hidden></video>
                        <img class="camera-capture-preview" id="file-camera-image" alt="Captured photo preview" hidden>
                        <p class="form-message camera-capture-message" id="file-camera-message" role="status" aria-live="polite"></p>
                    </div>
                    <div class="dialog-actions">
                        <button class="secondary-button" id="file-camera-choose-file" type="button">Choose File Instead</button>
                        <button class="secondary-button" id="file-camera-cancel" type="button">Cancel</button>
                        <button class="secondary-button" id="file-camera-retake" type="button" hidden>Retake</button>
                        <button class="primary-button" id="file-camera-capture" type="button" hidden>Capture Photo</button>
                        <button class="primary-button" id="file-camera-confirm" type="button" hidden>Use Photo</button>
                    </div>
                </div>
            </dialog>
        `);

        dialog = document.querySelector('#file-camera-dialog');
        video = document.querySelector('#file-camera-video');
        preview = document.querySelector('#file-camera-image');
        message = document.querySelector('#file-camera-message');
        captureButton = document.querySelector('#file-camera-capture');
        retakeButton = document.querySelector('#file-camera-retake');
        confirmButton = document.querySelector('#file-camera-confirm');
        chooseFileButton = document.querySelector('#file-camera-choose-file');

        captureButton.addEventListener('click', capturePhoto);
        retakeButton.addEventListener('click', () => startCamera(currentInput));
        confirmButton.addEventListener('click', useCapturedPhoto);
        chooseFileButton.addEventListener('click', () => {
            const input = currentInput;
            dialog.close();
            if (input) input.click();
        });
        document.querySelector('#file-camera-cancel').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', resetDialog);
    }

    function getCameraError(error) {
        if (!global.isSecureContext) {
            return 'Camera access requires a secure connection. Use Choose File Instead.';
        }
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            return 'This browser does not support camera access. Use Choose File Instead.';
        }
        if (error && ['NotAllowedError', 'PermissionDeniedError', 'SecurityError'].includes(error.name)) {
            return 'Camera permission was denied. Allow camera access in browser settings or choose a file instead.';
        }
        if (error && ['NotFoundError', 'DevicesNotFoundError'].includes(error.name)) {
            return 'No camera was found on this device. Choose a file instead.';
        }
        if (error && ['NotReadableError', 'TrackStartError'].includes(error.name)) {
            return 'The camera is unavailable or already in use. Close other camera apps or choose a file instead.';
        }
        return 'The camera could not be opened. Check browser permissions or choose a file instead.';
    }

    async function startCamera(input) {
        if (!input || !dialog.open) return;
        const thisRequest = ++requestId;
        stopStream();
        capturedFile = null;
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        video.hidden = true;
        preview.hidden = true;
        retakeButton.hidden = true;
        confirmButton.hidden = true;
        captureButton.hidden = true;
        message.textContent = 'Requesting camera access...';

        if (!global.isSecureContext || !navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            message.textContent = getCameraError();
            chooseFileButton.hidden = false;
            return;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: { facingMode: { ideal: 'environment' } },
            });
            if (thisRequest !== requestId || !dialog.open) {
                stream.getTracks().forEach((track) => track.stop());
                return;
            }

            currentStream = stream;
            video.srcObject = stream;
            video.hidden = false;
            await video.play();
            if (thisRequest === requestId && dialog.open) {
                message.textContent = 'Frame the equipment or error screen, then capture the photo.';
                captureButton.hidden = false;
                chooseFileButton.hidden = false;
            }
        } catch (error) {
            if (thisRequest !== requestId || !dialog.open) return;
            stopStream();
            video.hidden = true;
            message.textContent = getCameraError(error);
            chooseFileButton.hidden = false;
        }
    }

    function canvasBlob(canvas, quality) {
        return new Promise((resolve, reject) => {
            canvas.toBlob((blob) => {
                if (blob) resolve(blob);
                else reject(new Error('The captured image could not be prepared.'));
            }, 'image/jpeg', quality);
        });
    }

    async function createPhotoFile(input) {
        const sourceWidth = video.videoWidth;
        const sourceHeight = video.videoHeight;
        if (!sourceWidth || !sourceHeight) {
            throw new Error('The camera is not ready yet. Wait for the preview and try again.');
        }

        const maxBytes = Number(input.dataset.cameraMaxBytes) || (5 * 1024 * 1024);
        const initialScale = Math.min(
            1,
            MAX_IMAGE_DIMENSION / sourceWidth,
            MAX_IMAGE_DIMENSION / sourceHeight,
            Math.sqrt(MAX_IMAGE_PIXELS / (sourceWidth * sourceHeight))
        );
        let width = Math.max(1, Math.floor(sourceWidth * initialScale));
        let height = Math.max(1, Math.floor(sourceHeight * initialScale));
        const canvas = document.createElement('canvas');
        const context = canvas.getContext('2d');
        if (!context) throw new Error('This browser cannot prepare a camera photo.');

        for (let resizeAttempt = 0; resizeAttempt < 7; resizeAttempt += 1) {
            canvas.width = width;
            canvas.height = height;
            context.drawImage(video, 0, 0, width, height);
            for (const quality of [0.9, 0.82, 0.74, 0.66, 0.58]) {
                const blob = await canvasBlob(canvas, quality);
                if (blob.size <= maxBytes) {
                    return new File([blob], `camera-photo-${Date.now()}.jpg`, {
                        type: 'image/jpeg',
                        lastModified: Date.now(),
                    });
                }
            }
            width = Math.max(1, Math.floor(width * 0.8));
            height = Math.max(1, Math.floor(height * 0.8));
        }

        throw new Error('The captured photo exceeds this field’s file-size limit. Retake it closer to the subject or choose a smaller file.');
    }

    async function capturePhoto() {
        if (!currentInput || !currentStream) return;
        captureButton.disabled = true;
        message.textContent = 'Preparing photo preview...';
        try {
            capturedFile = await createPhotoFile(currentInput);
            previewUrl = URL.createObjectURL(capturedFile);
            preview.src = previewUrl;
            preview.hidden = false;
            video.hidden = true;
            stopStream();
            message.textContent = 'Review the photo. Retake it or use it for this upload.';
            captureButton.hidden = true;
            retakeButton.hidden = false;
            confirmButton.hidden = false;
        } catch (error) {
            message.textContent = error.message || 'The photo could not be captured.';
        } finally {
            captureButton.disabled = false;
        }
    }

    function useCapturedPhoto() {
        if (!currentInput || !capturedFile) return;
        const input = currentInput;
        const maxFiles = Number(input.dataset.cameraMaxFiles) || 5;

        try {
            const files = input.multiple ? Array.from(input.files || []) : [];
            if (input.multiple && files.length >= maxFiles) {
                message.textContent = `You may add a maximum of ${maxFiles} files. Remove a selected file before adding this photo.`;
                return;
            }

            const transfer = new DataTransfer();
            files.forEach((file) => transfer.items.add(file));
            transfer.items.add(capturedFile);
            input.files = transfer.files;
            if (!input.files || input.files.length !== files.length + 1) {
                throw new Error('This browser cannot attach the captured photo. Use Choose File Instead.');
            }
        } catch (error) {
            message.textContent = error.message || 'The captured photo could not be added. Use Choose File Instead.';
            return;
        }

        const changeEvent = new Event('change', { bubbles: true });
        dialog.close();
        input.dispatchEvent(changeEvent);
    }

    function attachInput(input) {
        if (!(input instanceof HTMLInputElement) || input.type !== 'file' || input.dataset.cameraCaptureReady === 'true') return;

        input.dataset.cameraCaptureReady = 'true';
        const wrapper = document.createElement('div');
        wrapper.className = 'camera-file-control';
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        const button = document.createElement('button');
        button.className = 'secondary-button camera-capture-trigger';
        button.type = 'button';
        button.textContent = 'Take Photo';
        button.addEventListener('click', () => {
            ensureDialog();
            resetDialog();
            currentInput = input;
            chooseFileButton.hidden = false;
            dialog.showModal();
            startCamera(input);
        });
        wrapper.appendChild(button);
    }

    function scan(root) {
        if (root instanceof HTMLInputElement && root.type === 'file') attachInput(root);
        if (root.querySelectorAll) root.querySelectorAll('input[type="file"]').forEach(attachInput);
    }

    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            mutation.addedNodes.forEach((node) => {
                if (node.nodeType === Node.ELEMENT_NODE) scan(node);
            });
        });
    });
    observer.observe(document.documentElement, { childList: true, subtree: true });
    document.addEventListener('DOMContentLoaded', () => scan(document), { once: true });
})(window);
