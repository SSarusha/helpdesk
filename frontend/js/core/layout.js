/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * Core Layout Manager: Partials Loading & Header Bindings
 */

'use strict';

class LayoutManager {
    static async loadPartial(selector, partialPath) {
        const container = document.querySelector(selector);
        if (!container) return;

        try {
            const res = await fetch(partialPath);
            if (res.ok) {
                const html = await res.text();
                container.innerHTML = html;
            }
        } catch (e) {
            console.error(`Failed to load partial from ${partialPath}:`, e);
        }
    }

    static bindUserMeta(user) {
        if (!user) return;
        const nameEls = document.querySelectorAll('#user-name, #admin-user-name, #technician-user-name');
        const unitEls = document.querySelectorAll('#user-unit, #admin-org-unit, #technician-org-unit');
        const roleEl = document.querySelector('.role-pill');
        nameEls.forEach((element) => {
            element.textContent = user.full_name || user.username || '';
        });
        unitEls.forEach((element) => {
            const unitLabel = user.parent_unit_name 
                ? `${user.parent_unit_name} / ${user.organization_unit || user.unit_name}`
                : (user.organization_unit || user.unit_name || 'Department');
            element.textContent = unitLabel;
        });
        if (roleEl) {
            roleEl.textContent = {
                SUBJECT: 'Subject',
                ADMIN: 'Admin',
                SYSTEM_USER: user.designation || 'AO / BO',
                TECHNICIAN: 'Technician',
                SUPER_ADMIN: 'Super Admin',
            }[user.role_name] || user.role_name;
        }

        const avatarCircles = document.querySelectorAll('.user-avatar-circle');
        avatarCircles.forEach((circle) => {
            const fullName = user.full_name || user.username || 'IA';
            const initials = fullName
                .split(' ')
                .filter(Boolean)
                .map((n) => n[0])
                .join('')
                .slice(0, 2)
                .toUpperCase();

            let initialsSpan = circle.querySelector('.avatar-initials');
            if (!initialsSpan) {
                circle.querySelectorAll('svg').forEach((s) => s.remove());
                Array.from(circle.childNodes).forEach((node) => {
                    if (node.nodeType === Node.TEXT_NODE) node.remove();
                });
                initialsSpan = document.createElement('span');
                initialsSpan.className = 'avatar-initials';
                circle.prepend(initialsSpan);
            }
            initialsSpan.textContent = initials;
        });
    }

    static bindProfile(user) {
        const profileButtons = document.querySelectorAll('.user-profile-badge');
        if (!user || profileButtons.length === 0 || document.querySelector('#profile-dialog')) return;

        document.body.insertAdjacentHTML('beforeend', `
            <dialog class="app-dialog profile-dialog" id="profile-dialog" aria-labelledby="profile-dialog-title">
                <div class="dialog-content">
                    <div class="dialog-header">
                        <h2 id="profile-dialog-title">Profile and account settings</h2>
                        <p class="dialog-sub">Manage your profile picture and password.</p>
                    </div>
                    <div class="dialog-body">
                        <section class="profile-summary" aria-label="Profile details">
                            <span class="profile-dialog-avatar" id="profile-dialog-avatar" aria-hidden="true">
                                <svg viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <dl class="profile-details">
                                <div><dt>Name</dt><dd id="profile-detail-name"></dd></div>
                                <div><dt>Department</dt><dd id="profile-detail-unit"></dd></div>
                                <div><dt>Role</dt><dd id="profile-detail-role"></dd></div>
                                <div><dt>Email</dt><dd id="profile-detail-email"></dd></div>
                            </dl>
                        </section>
                        <form id="profile-photo-form" class="profile-form">
                            <div class="form-group">
                                <label for="profile-picture-file">Profile picture</label>
                                <input type="file" id="profile-picture-file" name="profile_picture" data-camera-max-bytes="2097152" accept="image/jpeg,image/png,image/webp">
                                <p class="small-muted">JPEG, PNG, or WebP; maximum 2 MB. Choosing an image opens the crop tool.</p>
                            </div>
                            <p class="form-message" id="profile-photo-message" role="status" aria-live="polite"></p>
                            <div class="profile-form-actions">
                                <button type="submit" class="secondary-button" id="profile-photo-submit">Upload picture</button>
                                <button type="button" class="secondary-button" id="profile-photo-delete" hidden>Remove picture</button>
                            </div>
                        </form>
                        <form id="profile-password-form" class="profile-form" autocomplete="off">
                            <h3>Change password</h3>
                            <div class="form-group">
                                <label for="profile-current-password">Current password</label>
                                <input type="password" id="profile-current-password" autocomplete="new-password" required>
                            </div>
                            <div class="form-grid-2col">
                                <div class="form-group">
                                    <label for="profile-new-password">New password</label>
                                    <input type="password" id="profile-new-password" autocomplete="new-password" minlength="8" maxlength="72" required>
                                </div>
                                <div class="form-group">
                                    <label for="profile-confirm-password">Confirm new password</label>
                                    <input type="password" id="profile-confirm-password" autocomplete="new-password" minlength="8" maxlength="72" required>
                                </div>
                            </div>
                            <p class="small-muted">Use between 8 and 72 characters.</p>
                            <p class="form-message" id="profile-password-message" role="status" aria-live="polite"></p>
                            <div class="profile-form-actions">
                                <button type="submit" class="primary-button" id="profile-password-submit">Change password</button>
                            </div>
                        </form>
                    </div>
                    <div class="dialog-actions">
                        <button type="button" class="secondary-button" id="profile-dialog-close">Close</button>
                    </div>
                </div>
            </dialog>

            <!-- Profile Image Cropper Dialog -->
            <dialog class="app-dialog profile-crop-dialog" id="profile-crop-dialog" aria-labelledby="crop-dialog-title">
                <div class="dialog-content">
                    <div class="dialog-header">
                        <h2 id="crop-dialog-title">Crop Profile Picture</h2>
                        <p class="dialog-sub">Drag to reposition and adjust zoom to center your photo cleanly.</p>
                    </div>
                    <div class="dialog-body cropper-container">
                        <div class="cropper-stage" id="cropper-stage">
                            <canvas id="crop-canvas" width="280" height="280"></canvas>
                            <div class="cropper-mask-overlay" aria-hidden="true"></div>
                        </div>
                        <div class="cropper-controls">
                            <div class="cropper-control-row">
                                <label for="crop-zoom">Zoom</label>
                                <input type="range" id="crop-zoom" min="1.0" max="3.0" step="0.02" value="1.0">
                                <span id="crop-zoom-value">1.0x</span>
                            </div>
                            <div class="cropper-btn-group">
                                <button type="button" class="secondary-button compact-button" id="crop-rotate-btn">Rotate 90°</button>
                                <button type="button" class="secondary-button compact-button" id="crop-reset-btn">Reset</button>
                            </div>
                        </div>
                        <p class="form-message" id="crop-dialog-message" role="status" aria-live="polite"></p>
                    </div>
                    <div class="dialog-actions">
                        <button type="button" class="secondary-button" id="crop-cancel-btn">Cancel</button>
                        <button type="button" class="primary-button" id="crop-apply-btn">Crop &amp; Save</button>
                    </div>
                </div>
            </dialog>

            <!-- First Login Password Hygiene Dialog -->
            <dialog class="app-dialog first-login-dialog" id="first-login-dialog" aria-labelledby="first-login-title">
                <div class="dialog-content">
                    <div class="dialog-header">
                        <span class="dialog-badge">Security Notice</span>
                        <h2 id="first-login-title">Update Initial Password</h2>
                        <p class="dialog-sub">You are logged in with an initial or temporary password. Please set a new secure password.</p>
                    </div>
                    <div class="dialog-body">
                        <form id="first-login-password-form" autocomplete="off">
                            <div class="form-group">
                                <label for="first-login-current-pwd">Current password <span class="required-mark">*</span></label>
                                <input type="password" id="first-login-current-pwd" autocomplete="new-password" required>
                            </div>
                            <div class="form-group">
                                <label for="first-login-new-pwd">New password <span class="required-mark">*</span></label>
                                <input type="password" id="first-login-new-pwd" autocomplete="new-password" minlength="8" maxlength="72" required>
                            </div>
                            <div class="form-group">
                                <label for="first-login-confirm-pwd">Confirm new password <span class="required-mark">*</span></label>
                                <input type="password" id="first-login-confirm-pwd" autocomplete="new-password" minlength="8" maxlength="72" required>
                            </div>
                            <p class="small-muted">Minimum 8 characters.</p>
                            <p class="form-message" id="first-login-message" role="status" aria-live="polite"></p>
                            <div class="dialog-actions">
                                <button type="button" class="secondary-button" id="first-login-remind-later-btn">Remind Later</button>
                                <button type="submit" class="primary-button" id="first-login-submit-btn">Update Password</button>
                            </div>
                        </form>
                    </div>
                </div>
            </dialog>
        `);

        const dialog = document.querySelector('#profile-dialog');
        const profilePhotoForm = document.querySelector('#profile-photo-form');
        const profilePasswordForm = document.querySelector('#profile-password-form');
        const photoMessage = document.querySelector('#profile-photo-message');
        const passwordMessage = document.querySelector('#profile-password-message');
        const photoSubmit = document.querySelector('#profile-photo-submit');
        const photoDeleteBtn = document.querySelector('#profile-photo-delete');
        const passwordSubmit = document.querySelector('#profile-password-submit');
        const fallbackProfile = {
            full_name: user.full_name || user.username || '',
            unit_name: user.unit_name || user.organization_unit || '',
            role_name: user.role_name || '',
            email: user.email || '',
            profile_picture: false,
        };

        const updateAvatarElement = (container, photoUrl) => {
            if (!container) return;
            if (photoUrl) {
                container.classList.add('has-profile-photo');
                let image = container.querySelector('img');
                if (!image) {
                    image = document.createElement('img');
                    image.alt = '';
                    container.append(image);
                }
                image.src = photoUrl;
                image.onerror = () => {
                    container.classList.remove('has-profile-photo');
                    image.remove();
                };
            } else {
                container.classList.remove('has-profile-photo');
                const image = container.querySelector('img');
                if (image) image.remove();
            }
        };

        const setProfileDetails = (profile) => {
            const nameEl = document.querySelector('#profile-detail-name');
            const unitEl = document.querySelector('#profile-detail-unit');
            const roleEl = document.querySelector('#profile-detail-role');
            const emailEl = document.querySelector('#profile-detail-email');
            if (nameEl) nameEl.textContent = profile.full_name || '';
            if (unitEl) unitEl.textContent = profile.unit_name || '';
            if (roleEl) {
                roleEl.textContent = {
                    SYSTEM_USER: 'AO / BO',
                    SUPER_ADMIN: 'Super Admin',
                    ADMIN: 'Admin',
                    TECHNICIAN: 'Technician',
                    SUBJECT: 'Subject',
                }[profile.role_name] || profile.role_name || '';
            }
            if (emailEl) emailEl.textContent = profile.email || '';

            const photoUrl = profile.profile_picture ? `${window.api.baseUrl}profile/photo?v=${Date.now()}` : null;
            if (photoDeleteBtn) {
                photoDeleteBtn.hidden = !profile.profile_picture;
            }
            updateAvatarElement(document.querySelector('#profile-dialog-avatar'), photoUrl);
            document.querySelectorAll('.user-avatar-circle').forEach((avatar) => {
                updateAvatarElement(avatar, photoUrl);
            });
        };

        setProfileDetails(fallbackProfile);
        window.api.get('profile').then((response) => {
            if (response.profile) setProfileDetails(response.profile);
        }).catch((error) => {
            console.error('Unable to load profile details:', error);
            photoMessage.textContent = 'Profile details could not be refreshed.';
        });

        const clearProfilePasswordForm = () => {
            if (profilePasswordForm) profilePasswordForm.reset();
            const curr = document.querySelector('#profile-current-password');
            const nw = document.querySelector('#profile-new-password');
            const conf = document.querySelector('#profile-confirm-password');
            if (curr) curr.value = '';
            if (nw) nw.value = '';
            if (conf) conf.value = '';
            if (passwordMessage) {
                passwordMessage.textContent = '';
                passwordMessage.className = 'form-message';
            }
        };

        profileButtons.forEach((button) => {
            button.setAttribute('aria-controls', 'profile-dialog');
            button.addEventListener('click', () => {
                clearProfilePasswordForm();
                dialog.showModal();
            });
        });
        document.querySelector('#profile-dialog-close').addEventListener('click', () => {
            clearProfilePasswordForm();
            dialog.close();
        });
        dialog.addEventListener('close', clearProfilePasswordForm);

        // First login password prompt logic with "Remind Later"
        const firstLoginDialog = document.querySelector('#first-login-dialog');
        const firstLoginForm = document.querySelector('#first-login-password-form');
        const firstLoginMsg = document.querySelector('#first-login-message');
        const firstLoginRemindBtn = document.querySelector('#first-login-remind-later-btn');
        const firstLoginSubmitBtn = document.querySelector('#first-login-submit-btn');

        if (user.must_change_password) {
            const remindKey = `slr_pwd_remind_later_${user.user_id || user.username || 'user'}`;
            const isPostponed = sessionStorage.getItem(remindKey) === 'true';
            if (!isPostponed && firstLoginDialog) {
                firstLoginDialog.showModal();
            }
        }

        if (firstLoginRemindBtn) {
            firstLoginRemindBtn.addEventListener('click', () => {
                const remindKey = `slr_pwd_remind_later_${user.user_id || user.username || 'user'}`;
                sessionStorage.setItem(remindKey, 'true');
                if (firstLoginDialog) firstLoginDialog.close();
            });
        }

        if (firstLoginForm) {
            firstLoginForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (firstLoginMsg) firstLoginMsg.textContent = '';
                if (firstLoginSubmitBtn) firstLoginSubmitBtn.disabled = true;
                try {
                    const currentPwd = document.querySelector('#first-login-current-pwd').value;
                    const newPwd = document.querySelector('#first-login-new-pwd').value;
                    const confirmPwd = document.querySelector('#first-login-confirm-pwd').value;

                    const res = await window.api.post('profile/password', {
                        current_password: currentPwd,
                        new_password: newPwd,
                        confirm_password: confirmPwd,
                    });

                    if (firstLoginMsg) {
                        firstLoginMsg.textContent = res.message || 'Password changed successfully.';
                        firstLoginMsg.className = 'form-message success-message';
                    }
                    user.must_change_password = false;
                    sessionStorage.removeItem('slr_pwd_remind_later');
                    setTimeout(() => {
                        if (firstLoginDialog) firstLoginDialog.close();
                    }, 1200);
                } catch (err) {
                    if (firstLoginMsg) {
                        firstLoginMsg.textContent = err.message || 'Unable to update password.';
                        firstLoginMsg.className = 'form-message error-message';
                    }
                } finally {
                    if (firstLoginSubmitBtn) firstLoginSubmitBtn.disabled = false;
                }
            });
        }

        // Profile Photo Cropper logic
        const photoFileInput = document.querySelector('#profile-picture-file');
        const cropDialog = document.querySelector('#profile-crop-dialog');
        const cropCanvas = document.querySelector('#crop-canvas');
        const cropCtx = cropCanvas ? cropCanvas.getContext('2d') : null;
        const cropZoom = document.querySelector('#crop-zoom');
        const cropZoomValue = document.querySelector('#crop-zoom-value');
        const cropRotateBtn = document.querySelector('#crop-rotate-btn');
        const cropResetBtn = document.querySelector('#crop-reset-btn');
        const cropCancelBtn = document.querySelector('#crop-cancel-btn');
        const cropApplyBtn = document.querySelector('#crop-apply-btn');
        const cropMessage = document.querySelector('#crop-dialog-message');

        let cropImg = null;
        let cropZoomFactor = 1.0;
        let cropPanX = 0;
        let cropPanY = 0;
        let cropRotation = 0;
        let cropIsDragging = false;
        let cropDragStartX = 0;
        let cropDragStartY = 0;

        const renderCropper = () => {
            if (!cropCtx || !cropImg) return;
            const w = cropCanvas.width;
            const h = cropCanvas.height;
            cropCtx.clearRect(0, 0, w, h);

            cropCtx.save();
            cropCtx.translate(w / 2 + cropPanX, h / 2 + cropPanY);
            cropCtx.rotate((cropRotation * Math.PI) / 180);

            const isRotated90 = (cropRotation % 180) !== 0;
            const imgW = isRotated90 ? cropImg.height : cropImg.width;
            const imgH = isRotated90 ? cropImg.width : cropImg.height;
            const baseScale = Math.max(w / imgW, h / imgH);
            const scale = baseScale * cropZoomFactor;

            cropCtx.drawImage(
                cropImg,
                (-cropImg.width * scale) / 2,
                (-cropImg.height * scale) / 2,
                cropImg.width * scale,
                cropImg.height * scale
            );
            cropCtx.restore();
        };

        const resetCropper = () => {
            cropZoomFactor = 1.0;
            cropPanX = 0;
            cropPanY = 0;
            cropRotation = 0;
            if (cropZoom) cropZoom.value = '1.0';
            if (cropZoomValue) cropZoomValue.textContent = '1.0x';
            if (cropMessage) cropMessage.textContent = '';
            renderCropper();
        };

        if (photoFileInput) {
            photoFileInput.addEventListener('change', (e) => {
                const file = e.target.files && e.target.files[0];
                if (!file) return;

                if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                    photoMessage.textContent = 'Please choose a JPEG, PNG, or WebP image.';
                    photoMessage.className = 'form-message error-message';
                    photoFileInput.value = '';
                    return;
                }
                if (file.size > 2 * 1024 * 1024) {
                    photoMessage.textContent = 'Profile images must be no larger than 2 MB.';
                    photoMessage.className = 'form-message error-message';
                    photoFileInput.value = '';
                    return;
                }

                const reader = new FileReader();
                reader.onload = (ev) => {
                    const img = new Image();
                    img.onload = () => {
                        cropImg = img;
                        resetCropper();
                        if (cropDialog) cropDialog.showModal();
                    };
                    img.src = ev.target.result;
                };
                reader.readAsDataURL(file);
            });
        }

        if (cropCanvas) {
            const startDrag = (x, y) => {
                cropIsDragging = true;
                cropDragStartX = x - cropPanX;
                cropDragStartY = y - cropPanY;
            };
            const moveDrag = (x, y) => {
                if (!cropIsDragging) return;
                cropPanX = x - cropDragStartX;
                cropPanY = y - cropDragStartY;
                renderCropper();
            };
            const endDrag = () => {
                cropIsDragging = false;
            };

            cropCanvas.addEventListener('mousedown', (e) => startDrag(e.clientX, e.clientY));
            window.addEventListener('mousemove', (e) => moveDrag(e.clientX, e.clientY));
            window.addEventListener('mouseup', endDrag);

            cropCanvas.addEventListener('touchstart', (e) => {
                if (e.touches.length === 1) {
                    startDrag(e.touches[0].clientX, e.touches[0].clientY);
                }
            }, { passive: true });
            window.addEventListener('touchmove', (e) => {
                if (cropIsDragging && e.touches.length === 1) {
                    moveDrag(e.touches[0].clientX, e.touches[0].clientY);
                }
            }, { passive: true });
            window.addEventListener('touchend', endDrag);

            cropCanvas.addEventListener('wheel', (e) => {
                e.preventDefault();
                const delta = e.deltaY < 0 ? 0.05 : -0.05;
                cropZoomFactor = Math.min(3.0, Math.max(1.0, cropZoomFactor + delta));
                if (cropZoom) cropZoom.value = cropZoomFactor.toFixed(2);
                if (cropZoomValue) cropZoomValue.textContent = cropZoomFactor.toFixed(1) + 'x';
                renderCropper();
            }, { passive: false });
        }

        if (cropZoom) {
            cropZoom.addEventListener('input', () => {
                cropZoomFactor = parseFloat(cropZoom.value);
                if (cropZoomValue) cropZoomValue.textContent = cropZoomFactor.toFixed(1) + 'x';
                renderCropper();
            });
        }

        if (cropRotateBtn) {
            cropRotateBtn.addEventListener('click', () => {
                cropRotation = (cropRotation + 90) % 360;
                renderCropper();
            });
        }

        if (cropResetBtn) {
            cropResetBtn.addEventListener('click', resetCropper);
        }

        if (cropCancelBtn) {
            cropCancelBtn.addEventListener('click', () => {
                if (cropDialog) cropDialog.close();
                if (photoFileInput) photoFileInput.value = '';
            });
        }

        if (cropApplyBtn) {
            cropApplyBtn.addEventListener('click', async () => {
                if (!cropImg) return;
                cropApplyBtn.disabled = true;
                if (cropMessage) {
                    cropMessage.textContent = 'Processing and uploading...';
                    cropMessage.className = 'form-message';
                }

                try {
                    const outCanvas = document.createElement('canvas');
                    outCanvas.width = 400;
                    outCanvas.height = 400;
                    const outCtx = outCanvas.getContext('2d');

                    const scaleRatio = 400 / 280;
                    outCtx.translate(200 + cropPanX * scaleRatio, 200 + cropPanY * scaleRatio);
                    outCtx.rotate((cropRotation * Math.PI) / 180);

                    const isRotated90 = (cropRotation % 180) !== 0;
                    const imgW = isRotated90 ? cropImg.height : cropImg.width;
                    const imgH = isRotated90 ? cropImg.width : cropImg.height;
                    const baseScale = Math.max(280 / imgW, 280 / imgH);
                    const scale = baseScale * cropZoomFactor * scaleRatio;

                    outCtx.drawImage(
                        cropImg,
                        (-cropImg.width * scale) / 2,
                        (-cropImg.height * scale) / 2,
                        cropImg.width * scale,
                        cropImg.height * scale
                    );

                    const blob = await new Promise((resolve, reject) => {
                        outCanvas.toBlob((b) => b ? resolve(b) : reject(new Error('Canvas export failed')), 'image/jpeg', 0.92);
                    });

                    const formData = new FormData();
                    formData.append('profile_picture', blob, 'profile_cropped.jpg');

                    const response = await window.api.postForm('profile/photo', formData);
                    photoMessage.textContent = response.message || 'Profile picture updated.';
                    photoMessage.className = 'form-message success-message';
                    if (photoFileInput) photoFileInput.value = '';
                    if (cropDialog) cropDialog.close();

                    setProfileDetails({ ...fallbackProfile, profile_picture: true });
                    const profileResponse = await window.api.get('profile');
                    if (profileResponse.profile) setProfileDetails(profileResponse.profile);
                } catch (err) {
                    if (cropMessage) {
                        cropMessage.textContent = err.message || 'Could not save profile picture.';
                        cropMessage.className = 'form-message error-message';
                    }
                } finally {
                    cropApplyBtn.disabled = false;
                }
            });
        }

        profilePhotoForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            photoMessage.textContent = '';
            photoSubmit.disabled = true;
            try {
                const formData = new FormData(profilePhotoForm);
                const response = await window.api.postForm('profile/photo', formData);
                photoMessage.textContent = response.message || 'Profile picture updated.';
                profilePhotoForm.reset();
                setProfileDetails({ ...fallbackProfile, profile_picture: true });
                const profileResponse = await window.api.get('profile');
                if (profileResponse.profile) setProfileDetails(profileResponse.profile);
            } catch (error) {
                photoMessage.textContent = error.message || 'Profile picture could not be uploaded.';
            } finally {
                photoSubmit.disabled = false;
            }
        });

        if (photoDeleteBtn) {
            photoDeleteBtn.addEventListener('click', async () => {
                photoMessage.textContent = '';
                photoDeleteBtn.disabled = true;
                try {
                    const response = await window.api.post('profile/photo/delete', {});
                    photoMessage.textContent = response.message || 'Profile picture removed.';
                    photoMessage.className = 'form-message success-message';
                    profilePhotoForm.reset();
                    setProfileDetails({ ...fallbackProfile, profile_picture: false });
                    const profileResponse = await window.api.get('profile');
                    if (profileResponse.profile) setProfileDetails(profileResponse.profile);
                } catch (error) {
                    photoMessage.textContent = error.message || 'Profile picture could not be removed.';
                    photoMessage.className = 'form-message error-message';
                } finally {
                    photoDeleteBtn.disabled = false;
                }
            });
        }

        profilePasswordForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            passwordMessage.textContent = '';
            passwordSubmit.disabled = true;
            try {
                const response = await window.api.post('profile/password', {
                    current_password: document.querySelector('#profile-current-password').value,
                    new_password: document.querySelector('#profile-new-password').value,
                    confirm_password: document.querySelector('#profile-confirm-password').value,
                });
                passwordMessage.textContent = response.message || 'Password changed.';
                profilePasswordForm.reset();
                if (user.must_change_password) {
                    user.must_change_password = false;
                    sessionStorage.removeItem('slr_pwd_remind_later');
                    passwordMessage.textContent = 'Password updated successfully. You may now continue using the system.';
                    passwordMessage.className = 'form-message success-message';
                }
            } catch (error) {
                passwordMessage.textContent = error.message || 'Password could not be changed.';
            } finally {
                passwordSubmit.disabled = false;
            }
        });
    }

    static bindLogout() {
        const logoutBtn = document.querySelector('#logout-button, #signout-button');
        if (logoutBtn) {
            logoutBtn.addEventListener('click', (e) => {
                e.preventDefault();
                window.auth.logout();
            });
        }
    }

    static bindMobileNavigation() {
        const toggle = document.querySelector('.mobile-nav-toggle');
        const sidebar = document.querySelector('#dashboard-sidebar');
        if (!toggle || !sidebar) return;

        const backdrop = document.createElement('button');
        backdrop.className = 'mobile-nav-backdrop';
        backdrop.type = 'button';
        backdrop.setAttribute('aria-label', 'Close navigation menu');
        backdrop.hidden = true;
        document.body.append(backdrop);

        const closeMenu = (restoreFocus = false) => {
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-label', 'Open navigation menu');
            document.body.classList.remove('mobile-nav-open');
            backdrop.hidden = true;
            if (restoreFocus) toggle.focus();
        };

        toggle.addEventListener('click', () => {
            if (window.innerWidth <= 820) {
                const shouldOpen = toggle.getAttribute('aria-expanded') !== 'true';
                if (!shouldOpen) {
                    closeMenu(true);
                    return;
                }

                toggle.setAttribute('aria-expanded', 'true');
                toggle.setAttribute('aria-label', 'Close navigation menu');
                document.body.classList.add('mobile-nav-open');
                backdrop.hidden = false;
                const firstNavItem = sidebar.querySelector('button, a');
                if (firstNavItem) firstNavItem.focus();
            } else {
                document.body.classList.toggle('sidebar-collapsed');
            }
        });

        // Keep topbar page title in sync on sidebar clicks
        document.addEventListener('click', (event) => {
            const btn = event.target.closest('.sidebar-nav-item, [data-view]');
            if (btn) {
                const span = btn.querySelector('span:not(.nav-badge-pill):not(.nav-badge)');
                const titleEl = document.querySelector('#topbar-active-title');
                if (span && titleEl) {
                    titleEl.textContent = span.textContent.trim();
                }
            }
        });

        backdrop.addEventListener('click', () => closeMenu(true));
        sidebar.addEventListener('click', (event) => {
            if (event.target.closest('[data-view]')) closeMenu(true);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
                closeMenu(true);
            }
        });
        window.matchMedia('(min-width: 820px)').addEventListener('change', (event) => {
            if (event.matches) closeMenu();
        });
    }

    static bindGlobalSearch() {
        const topbar = document.querySelector('.topbar-left');
        if (!topbar || document.querySelector('#topbar-search-wrap')) return;

        const searchWrap = document.createElement('div');
        searchWrap.id = 'topbar-search-wrap';
        searchWrap.className = 'topbar-search-wrap';
        searchWrap.innerHTML = `
            <input type="search" id="topbar-search-input" class="topbar-search-input" placeholder="Quick search..." aria-label="Quick search ticket or serial number">
            <button type="button" id="topbar-search-btn" class="topbar-search-btn" aria-label="Search">
                <svg viewBox="0 0 20 20" fill="currentColor" width="15" height="15"><path fill-rule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clip-rule="evenodd"/></svg>
            </button>
        `;
        topbar.appendChild(searchWrap);

        const executeSearch = () => {
            const input = document.querySelector('#topbar-search-input');
            const q = input ? input.value.trim() : '';
            if (!q) return;

            // Check if page has specialized search handlers
            const techTicketSearch = document.querySelector('#technician-tickets-search');
            if (techTicketSearch) {
                techTicketSearch.value = q;
                techTicketSearch.dispatchEvent(new Event('input'));
                return;
            }

            const adminTicketSearch = document.querySelector('#triage-search-term');
            if (adminTicketSearch) {
                const switchBtn = document.querySelector('[data-view="triage"]');
                if (switchBtn) switchBtn.click();
                adminTicketSearch.value = q;
                document.querySelector('#triage-search-btn')?.click();
                return;
            }

            const pageSearchInput = document.querySelector('#ticket-search-term, #subject-ticket-search-term');
            if (pageSearchInput) {
                pageSearchInput.value = q;
                document.querySelector('#search-tickets, #subject-search-tickets')?.click();
            }
        };

        searchWrap.querySelector('#topbar-search-btn')?.addEventListener('click', executeSearch);
        searchWrap.querySelector('#topbar-search-input')?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                executeSearch();
            }
        });
    }
}

window.layout = LayoutManager;

document.addEventListener('DOMContentLoaded', () => {
    LayoutManager.bindMobileNavigation();
    LayoutManager.bindGlobalSearch();
});
