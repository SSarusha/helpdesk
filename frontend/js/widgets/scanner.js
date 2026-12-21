/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * Barcode & QR Code Camera Scanner Widget
 */

'use strict';

class BarcodeScannerWidget {
    constructor() {
        this.stream = null;
        this.animFrame = null;
        this.session = 0;
    }

    async start(videoEl, messageEl, onDetected) {
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices?.getUserMedia) {
            if (messageEl) {
                messageEl.textContent = 'Camera barcode scanning is not supported by this browser. Enter the serial number in the search field instead.';
            }
            return false;
        }

        const currentSession = ++this.session;
        if (messageEl) messageEl.textContent = 'Starting camera…';

        try {
            const supportedFormats = await window.BarcodeDetector.getSupportedFormats();
            if (currentSession !== this.session) return false;

            const formats = ['code_128', 'code_39', 'qr_code', 'ean_13', 'ean_8', 'upc_a', 'upc_e']
                .filter((f) => supportedFormats.includes(f));

            if (formats.length === 0) {
                if (messageEl) messageEl.textContent = 'This browser cannot scan standard barcodes. Search by serial number instead.';
                return false;
            }

            const detector = new window.BarcodeDetector({ formats });
            const stream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: { facingMode: { ideal: 'environment' } },
            });

            if (currentSession !== this.session) {
                stream.getTracks().forEach((t) => t.stop());
                return false;
            }

            this.stream = stream;
            videoEl.srcObject = stream;
            await videoEl.play();

            if (messageEl) messageEl.textContent = 'Camera ready. Hold the barcode or QR code inside the frame.';
            this.scanFrame(detector, videoEl, messageEl, onDetected, currentSession);
            return true;
        } catch (err) {
            if (currentSession !== this.session) return false;
            this.stop(videoEl);
            if (messageEl) {
                messageEl.textContent = err.name === 'NotAllowedError'
                    ? 'Camera permission was denied. Allow camera access or search by serial number.'
                    : `Could not start scanner: ${err.message || 'camera unavailable'}`;
            }
            return false;
        }
    }

    scanFrame(detector, videoEl, messageEl, onDetected, currentSession) {
        if (currentSession !== this.session || !this.stream) return;

        if (videoEl.readyState < HTMLMediaElement.HAVE_CURRENT_DATA) {
            this.animFrame = requestAnimationFrame(() => this.scanFrame(detector, videoEl, messageEl, onDetected, currentSession));
            return;
        }

        detector.detect(videoEl).then((codes) => {
            const serial = codes.find((c) => typeof c.rawValue === 'string' && c.rawValue.trim())?.rawValue.trim();
            if (serial) {
                this.stop(videoEl);
                onDetected(serial);
            } else if (currentSession === this.session && this.stream) {
                this.animFrame = requestAnimationFrame(() => this.scanFrame(detector, videoEl, messageEl, onDetected, currentSession));
            }
        }).catch((err) => {
            if (currentSession === this.session) {
                this.stop(videoEl);
                if (messageEl) messageEl.textContent = `Scanning stopped: ${err.message || 'Read error'}`;
            }
        });
    }

    stop(videoEl) {
        this.session += 1;
        if (this.animFrame !== null) {
            cancelAnimationFrame(this.animFrame);
            this.animFrame = null;
        }
        if (this.stream) {
            this.stream.getTracks().forEach((t) => t.stop());
            this.stream = null;
        }
        if (videoEl) {
            videoEl.pause();
            videoEl.srcObject = null;
        }
    }
}

window.scannerWidget = new BarcodeScannerWidget();
