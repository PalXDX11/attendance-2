(() => {
    const modelUrl = 'https://cdn.jsdelivr.net/gh/justadudewhohacks/face-api.js@0.22.2/weights';
    let faceModels = null;
    let ocrWorkerPromise = null;

    const loadFaceModels = async () => {
        const api = window.faceapi;
        if (!api) throw new Error('Face matching could not load. Check your internet connection and reload.');
        if (!faceModels) {
            faceModels = Promise.all([
                api.nets.tinyFaceDetector.loadFromUri(modelUrl),
                api.nets.faceLandmark68Net.loadFromUri(modelUrl),
                api.nets.faceRecognitionNet.loadFromUri(modelUrl)
            ]);
        }
        await faceModels;
    };

    const loadOcrWorker = async () => {
        if (!window.Tesseract) throw new Error('ID text reading could not load. You can still enter your name manually.');
        if (!ocrWorkerPromise) ocrWorkerPromise = window.Tesseract.createWorker('eng');
        try {
            return await ocrWorkerPromise;
        } catch (error) {
            ocrWorkerPromise = null;
            throw error;
        }
    };

    const idProfileFromOcr = (text) => {
        const lines = (text || '').split(/\r?\n/)
            .map((line) => line.replace(/\s+/g, ' ').trim())
            .filter(Boolean);
        const labelPattern = '(?:SURNAME|LAST\\s+NAME|FAMILY\\s+NAME|GIVEN\\s+NAMES?|FIRST\\s+NAME|FORENAME|MIDDLE\\s+NAME|ADDRESS|RESIDENCE|ID\\s*(?:NO\\.?|NUMBER)|IDENTIFICATION\\s*(?:NO\\.?|NUMBER)|LICENSE\\s*(?:NO\\.?|NUMBER)|PASSPORT\\s*(?:NO\\.?|NUMBER)|PCN|CRN|PHILSYS\\s*(?:NO\\.?|NUMBER))';
        const findValue = (labels, multiline = false) => {
            const pattern = new RegExp(`^\\s*(?:${labels})\\s*(?::|#|-)?\\s*(.*)$`, 'i');
            for (let index = 0; index < lines.length; index++) {
                const match = lines[index].match(pattern);
                if (!match) continue;
                let value = match[1].trim();
                if (!value && lines[index + 1] && !new RegExp(`^\\s*${labelPattern}\\b`, 'i').test(lines[index + 1])) {
                    value = lines[index + 1].trim();
                    index++;
                }
                if (multiline && value) {
                    for (let next = index + 1; next < lines.length && next <= index + 2; next++) {
                        if (new RegExp(`^\\s*${labelPattern}\\b`, 'i').test(lines[next])) break;
                        value += ', ' + lines[next];
                    }
                }
                return value.replace(/^[\s:;#-]+|[\s;]+$/g, '').slice(0, multiline ? 255 : 100);
            }
            return '';
        };
        const firstName = findValue('GIVEN\\s+NAMES?|FIRST\\s+NAME|FORENAME');
        return {
            first_name: firstName,
            middle_name: findValue('MIDDLE\\s+NAME'),
            last_name: findValue('SURNAME|LAST\\s+NAME|FAMILY\\s+NAME'),
            id_number: findValue('ID\\s*(?:NO\\.?|NUMBER)|IDENTIFICATION\\s*(?:NO\\.?|NUMBER)|LICENSE\\s*(?:NO\\.?|NUMBER)|PASSPORT\\s*(?:NO\\.?|NUMBER)|PCN|CRN|PHILSYS\\s*(?:NO\\.?|NUMBER)'),
            address: findValue('ADDRESS|RESIDENCE', true)
        };
    };

    const idTypeKey = (label) => {
        const value = (label || '').toLowerCase();
        if (value.includes('national id')) return 'national_id';
        if (value.includes("driver's license")) return 'drivers_license';
        if (value === 'passport') return 'passport';
        if (value === 'umid') return 'umid';
        if (value.includes('sss')) return 'sss';
        if (value.includes('gsis')) return 'gsis';
        if (value.includes('philhealth')) return 'philhealth';
        if (value.includes('postal')) return 'postal_id';
        if (value.includes('voter')) return 'voter_id';
        if (value.includes('prc')) return 'prc_id';
        if (value.includes('tin')) return 'tin_id';
        if (value.includes('pwd')) return 'pwd_id';
        if (value.includes('senior citizen')) return 'senior_citizen_id';
        return null;
    };

    const detectIdType = (text, selectedKey) => {
        const value = (text || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase();
        const candidates = [];
        const checks = [
            ['drivers_license', /\bDRIVER'?S?\s+LICEN[CS]E\b|\bLAND TRANSPORTATION OFFICE\b|\bLTO\b/],
            ['national_id', /\bPHILSYS\b|\bPHIL(?:IPPINE)?\s+ID(?:ENTIFICATION)?\b|\bE.?PHILID\b|\bNATIONAL ID\b/],
            ['passport', /\bPASSPORT\b/],
            ['umid', /\bUMID\b|\bUNIFIED MULTI.?PURPOSE ID\b/],
            ['philhealth', /\bPHILHEALTH\b|\bPHILIPPINE HEALTH INSURANCE\b/],
            ['gsis', /\bGSIS\b|\bGOVERNMENT SERVICE INSURANCE SYSTEM\b/],
            ['sss', /\bSSS\b|\bSOCIAL SECURITY SYSTEM\b/],
            ['postal_id', /\bPOSTAL ID\b|\bPHILIPPINE POST\b/],
            ['voter_id', /\bVOTER'?S? ID\b|\bCOMELEC\b|\bCOMMISSION ON ELECTIONS\b/],
            ['prc_id', /\bPRC ID\b|\bPROFESSIONAL REGULATION COMMISSION\b|\bPROFESSIONAL IDENTIFICATION CARD\b/],
            ['tin_id', /\bTIN ID\b|\bTAX IDENTIFICATION NUMBER\b|\bBUREAU OF INTERNAL REVENUE\b|\bBIR\b/],
            ['pwd_id', /\bPWD ID\b|\bPERSONS? WITH DISABILIT(?:Y|IES)\b/],
            ['senior_citizen_id', /\bSENIOR CITIZEN\b|\bOSCA\b/]
        ];
        checks.forEach(([key, pattern]) => {
            if (pattern.test(value)) candidates.push(key);
        });
        if (selectedKey && candidates.includes(selectedKey)) return selectedKey;
        return candidates.length === 1 ? candidates[0] : null;
    };

    const setButtonVisible = (button, visible) => {
        if (!button) return;
        button.hidden = !visible;
        button.style.display = visible ? '' : 'none';
    };

    const cameraErrorMessage = (error) => {
        if (!window.isSecureContext) {
            return 'Camera access requires HTTPS or localhost. Open this site through localhost or a secure HTTPS address.';
        }
        if (error && (error.name === 'NotAllowedError' || error.name === 'PermissionDeniedError')) {
            return 'Camera permission is blocked for this site. Allow camera access in your browser’s site settings, then reload this page.';
        }
        if (error && error.name === 'NotFoundError') {
            return 'No camera was found. Connect a camera or upload a clear photo instead.';
        }
        if (error && (error.name === 'NotReadableError' || error.name === 'TrackStartError')) {
            return 'The camera is busy or unavailable. Close other apps using it and try again, or upload a clear photo.';
        }
        return 'Could not open the camera. Check browser camera permissions or upload a clear photo instead.';
    };

    document.querySelectorAll('[data-camera-form]').forEach((form) => {
        const video = form.querySelector('[data-camera-video]');
        const startButton = form.querySelector('[data-camera-start]');
        const status = form.querySelector('[data-capture-status]');
        const faceStatus = form.querySelector('[data-face-status]');
        const faceDescriptor = form.querySelector('[data-face-descriptor]');
        const faceRetakeButton = form.querySelector('[data-face-retake]');
        const nameInput = form.querySelector('[data-id-name]');
        const ocrStatus = form.querySelector('[data-ocr-status]');
        const idTypeSelect = form.querySelector('[data-id-type-select]');
        const idTypeScanInput = form.querySelector('[data-id-type-scan]');
        const idTypeScanStatus = form.querySelector('[data-id-type-scan-status]');
        const idCameraStreams = { front: null, back: null };
        const imageInputRevisions = new WeakMap();
        let stream = null;
        let cameraStarting = false;
        let liveCheckRunning = false;
        let faceTask = Promise.resolve();
        let faceRevision = 0;
        const ocrRevisions = { front: 0, back: 0 };
        const idTexts = { front: null, back: null };
        const idScanErrors = { front: false, back: false };
        const idOcrProfiles = { front: {}, back: {} };
        const idOcrTasks = { front: Promise.resolve(), back: Promise.resolve() };
        const registrationSteps = Array.from(form.querySelectorAll('[data-registration-step]'));
        const registrationProgress = Array.from(form.querySelectorAll('[data-registration-progress]'));
        let currentRegistrationStep = 0;
        let nameEdited = Boolean(nameInput && nameInput.value.trim());
        let ocrNameSuggestion = '';

        form.querySelectorAll('button[hidden]').forEach((button) => setButtonVisible(button, false));
        const showRegistrationStep = (index) => {
            currentRegistrationStep = Math.max(0, Math.min(index, registrationSteps.length - 1));
            registrationSteps.forEach((step, stepIndex) => {
                step.hidden = stepIndex !== currentRegistrationStep;
                step.style.display = stepIndex === currentRegistrationStep ? '' : 'none';
            });
            registrationProgress.forEach((item, stepIndex) => {
                if (stepIndex === currentRegistrationStep) {
                    item.setAttribute('aria-current', 'step');
                } else {
                    item.removeAttribute('aria-current');
                }
                item.classList.toggle('complete', stepIndex < currentRegistrationStep);
            });
            const heading = registrationSteps[currentRegistrationStep].querySelector('h2');
            if (heading) heading.focus({ preventScroll: true });
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
        };
        const validateRegistrationStep = (index, reportErrors = true) => {
            const step = registrationSteps[index];
            const password = index === 0 ? form.querySelector('[name="password"]') : null;
            const confirmation = index === 0 ? form.querySelector('[name="confirm"]') : null;
            if (confirmation) confirmation.setCustomValidity('');
            const fields = Array.from(step.querySelectorAll('input, select, textarea'))
                .filter((field) => field.willValidate);
            const invalid = fields.find((field) => !field.checkValidity());
            if (invalid) {
                if (reportErrors) invalid.reportValidity();
                return false;
            }
            if (password && confirmation && password.value !== confirmation.value) {
                if (reportErrors) {
                    confirmation.setCustomValidity('The two passwords do not match.');
                    confirmation.reportValidity();
                    [password, confirmation].forEach((input) => {
                        input.addEventListener('input', () => confirmation.setCustomValidity(''), { once: true });
                    });
                }
                return false;
            }
            if (index === 1) {
                const missingPhoto = ['id_front_image', 'id_back_image']
                    .find((name) => !form.querySelector(`[data-image-value="${name}"]`)?.value);
                if (missingPhoto) {
                    if (reportErrors) {
                        const side = missingPhoto === 'id_front_image' ? 'front' : 'back';
                        const cameraStatus = form.querySelector(`[data-id-camera-status="${side}"]`);
                        if (cameraStatus) cameraStatus.textContent = `Capture or upload the ID ${side} before continuing.`;
                        const startButton = form.querySelector(`[data-id-camera-start="${side}"]`);
                        if (startButton) startButton.focus();
                    }
                    return false;
                }
            }
            return true;
        };
        form.querySelectorAll('[data-registration-next]').forEach((button) => {
            button.addEventListener('click', async () => {
                if (!validateRegistrationStep(currentRegistrationStep)) return;
                if (currentRegistrationStep === 1) {
                    await Promise.all([idOcrTasks.front, idOcrTasks.back]);
                }
                showRegistrationStep(currentRegistrationStep + 1);
            });
        });
        form.querySelectorAll('[data-registration-back]').forEach((button) => {
            button.addEventListener('click', () => showRegistrationStep(currentRegistrationStep - 1));
        });
        if (registrationSteps.length) showRegistrationStep(0);

        if (nameInput) nameInput.addEventListener('input', () => { nameEdited = true; });
        form.querySelectorAll('[data-id-profile]').forEach((input) => {
            input.addEventListener('input', () => { input.dataset.ocrFilled = ''; });
        });

        const refreshIdProfileSuggestions = () => {
            const merged = {};
            ['first_name', 'middle_name', 'last_name', 'id_number', 'address'].forEach((key) => {
                merged[key] = idOcrProfiles.front[key] || idOcrProfiles.back[key] || '';
                const input = form.querySelector(`[data-id-profile="${key}"]`);
                if (input && (input.value.trim() === '' || input.dataset.ocrFilled === 'true')) {
                    input.value = merged[key];
                    input.dataset.ocrFilled = merged[key] ? 'true' : '';
                }
            });
            const fullName = [merged.first_name, merged.middle_name, merged.last_name].filter(Boolean).join(' ');
            const suggestion = fullName;
            if (nameInput && !nameEdited && (nameInput.value.trim() === '' || nameInput.value === ocrNameSuggestion)) {
                nameInput.value = suggestion;
                ocrNameSuggestion = suggestion;
            }
            const profileStatus = form.querySelector('[data-id-profile-status]');
            if (profileStatus) {
                const found = Object.keys(merged).filter((key) => merged[key]);
                profileStatus.textContent = found.length
                    ? `OCR suggestions added for: ${found.map((key) => key.replace(/_/g, ' ')).join(', ')}. Please verify and edit them.`
                    : 'No name, ID number, or address fields were clear enough to suggest. Enter them manually if needed.';
            }
        };

        const stopCamera = () => {
            if (stream) {
                stream.getTracks().forEach((track) => track.stop());
                stream = null;
            }
            if (video) {
                video.pause();
                video.srcObject = null;
                video.hidden = true;
            }
        };

        const stopIdCamera = (side) => {
            if (idCameraStreams[side]) {
                idCameraStreams[side].getTracks().forEach((track) => track.stop());
                idCameraStreams[side] = null;
            }
            const idVideo = form.querySelector(`[data-id-camera-video="${side}"]`);
            const idTakeButton = form.querySelector(`[data-id-camera-take="${side}"]`);
            if (idVideo) {
                idVideo.pause();
                idVideo.srcObject = null;
                idVideo.hidden = true;
            }
            setButtonVisible(idTakeButton, false);
        };

        const stopIdCameras = () => {
            stopIdCamera('front');
            stopIdCamera('back');
        };

        const invalidateImageInput = (name) => {
            const input = form.querySelector(`[data-image-input="${name}"]`);
            if (input) imageInputRevisions.set(input, (imageInputRevisions.get(input) || 0) + 1);
        };

        const clearCaptureImage = (name, message = '') => {
            const field = form.querySelector(`[data-image-value="${name}"]`);
            const preview = form.querySelector(`[data-preview="${name}"]`);
            const fileInput = form.querySelector(`[data-image-input="${name}"]`);
            invalidateImageInput(name);
            if (field) field.value = '';
            if (preview) {
                preview.removeAttribute('src');
                preview.hidden = true;
            }
            if (fileInput) fileInput.value = '';

            if (name === 'face_image') {
                faceRevision++;
                faceTask = Promise.resolve();
                if (faceDescriptor) faceDescriptor.value = '';
                if (faceStatus) faceStatus.textContent = message;
                setButtonVisible(faceRetakeButton, false);
                stopCamera();
                return;
            }

            const side = name === 'id_front_image' ? 'front' : 'back';
            const retakeButton = form.querySelector(`[data-id-image-retake="${side}"]`);
            const removeButton = form.querySelector(`[data-id-image-remove="${side}"]`);
            const cameraStatus = form.querySelector(`[data-id-camera-status="${side}"]`);
            ocrRevisions[side]++;
            idTexts[side] = null;
            idScanErrors[side] = false;
            idOcrProfiles[side] = {};
            idOcrTasks[side] = Promise.resolve();
            setButtonVisible(retakeButton, false);
            setButtonVisible(removeButton, false);
            if (cameraStatus) cameraStatus.textContent = message;
            if (side === 'front' && ocrStatus) ocrStatus.textContent = '';
            stopIdCamera(side);
            refreshIdProfileSuggestions();
            updateIdTypeScan();
        };

        const captureIdImage = (side) => {
            const idVideo = form.querySelector(`[data-id-camera-video="${side}"]`);
            const cameraStatus = form.querySelector(`[data-id-camera-status="${side}"]`);
            const name = side === 'front' ? 'id_front_image' : 'id_back_image';
            if (!idCameraStreams[side]) return;
            if (!idVideo || !idVideo.videoWidth || !idVideo.videoHeight) {
                clearCaptureImage(name, 'Camera capture failed. Upload or capture the ID again.');
                return;
            }
            try {
                const scale = Math.min(1, 1600 / Math.max(idVideo.videoWidth, idVideo.videoHeight));
                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(idVideo.videoWidth * scale));
                canvas.height = Math.max(1, Math.round(idVideo.videoHeight * scale));
                const context = canvas.getContext('2d');
                if (!context) throw new Error('Image processing is unavailable. Upload or capture the ID again.');
                context.drawImage(idVideo, 0, 0, canvas.width, canvas.height);
                const image = canvas.toDataURL('image/jpeg', 0.88);
                stopIdCamera(side);
                if (cameraStatus) cameraStatus.textContent = 'Photo captured. Reading the ID text...';
                setImage(name, image);
            } catch (error) {
                clearCaptureImage(name, error.message || 'Could not capture the ID. Please try again.');
            }
        };

        const clearIdImage = (side) => {
            const name = side === 'front' ? 'id_front_image' : 'id_back_image';
            clearCaptureImage(name, `ID ${side} photo removed. Upload or capture a new one when ready.`);
        };

        const averagePoint = (points) => {
            const total = points.reduce((sum, point) => {
                sum.x += point.x;
                sum.y += point.y;
                return sum;
            }, { x: 0, y: 0 });
            return {
                x: total.x / points.length,
                y: total.y / points.length,
            };
        };

        const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);

        const faceTurnAmount = (landmarks) => {
            const leftEyeCenter = averagePoint(landmarks.getLeftEye());
            const rightEyeCenter = averagePoint(landmarks.getRightEye());
            const noseCenter = averagePoint(landmarks.getNose());
            const eyeDistance = distance(leftEyeCenter, rightEyeCenter) || 1;
            return (noseCenter.x - ((leftEyeCenter.x + rightEyeCenter.x) / 2)) / eyeDistance;
        };

        const isFaceCentered = (face, source) => {
            const box = face.detection && face.detection.box;
            if (!box || !source.videoWidth || !source.videoHeight) return false;
            const centerX = (box.x + box.width / 2) / source.videoWidth;
            const centerY = (box.y + box.height / 2) / source.videoHeight;
            const faceWidth = box.width / source.videoWidth;
            return centerX >= 0.3 && centerX <= 0.7 &&
                centerY >= 0.2 && centerY <= 0.8 &&
                faceWidth >= 0.12 && faceWidth <= 0.7;
        };

        const analyzeFace = (image) => {
            if (!faceDescriptor || !faceStatus) return Promise.resolve();
            const revision = ++faceRevision;
            faceDescriptor.value = '';
            faceStatus.textContent = 'Checking the verified live face...';
            faceTask = (async () => {
                await loadFaceModels();
                const faces = await window.faceapi.detectAllFaces(
                    image,
                    new window.faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 })
                ).withFaceLandmarks().withFaceDescriptors();
                if (faces.length !== 1) {
                    throw new Error(faces.length === 0
                        ? 'No face was found. Use a brighter, front-facing camera view.'
                        : 'More than one face was found. Use a photo with only you in the frame.');
                }
                const face = faces[0];
                if (revision === faceRevision) {
                    faceDescriptor.value = JSON.stringify(Array.from(face.descriptor));
                    faceStatus.textContent = 'Face scan complete. Comparing it with the enrolled template.';
                }
            })().catch((error) => {
                if (revision === faceRevision) {
                    clearCaptureImage('face_image', `${error.message || 'Face scan failed.'} Please start verification again.`);
                }
            });
            return faceTask;
        };

        const runLiveFaceCheck = async () => {
            await loadFaceModels();
            const api = window.faceapi;
            const startedAt = Date.now();
            const timeoutMs = 30000;
            const centerTurnLimit = 0.14;
            const turnThreshold = 0.14;
            let centerSamples = [];
            let centerTurn = null;
            let firstTurnDirection = 0;
            let firstTurnDetected = false;
            let oppositeTurnDetected = false;
            let centeredReturnFrames = 0;

            while (Date.now() - startedAt < timeoutMs) {
                if (!stream || !video.videoWidth || !video.videoHeight) {
                    throw new Error('The camera stopped before verification completed. Start again.');
                }

                const faces = await api.detectAllFaces(
                    video,
                    new api.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 })
                ).withFaceLandmarks();

                if (faces.length > 1) {
                    throw new Error('More than one face was found. Make sure only you are in the camera view.');
                }
                if (faces.length === 1) {
                    const face = faces[0];
                    const turn = faceTurnAmount(face.landmarks);
                    if (!isFaceCentered(face, video)) {
                        centerSamples = [];
                        centeredReturnFrames = 0;
                        if (status) status.textContent = 'Move your face to the center of the frame and look straight at the camera.';
                    } else if (centerTurn === null) {
                        if (Math.abs(turn) <= centerTurnLimit) {
                            centerSamples.push(turn);
                            if (centerSamples.length >= 5) {
                                centerTurn = centerSamples.reduce((sum, sample) => sum + sample, 0) / centerSamples.length;
                                if (status) status.textContent = 'Look slightly left, then slightly right, and return to the center.';
                            } else if (status) {
                                status.textContent = 'Center your face and look straight at the camera.';
                            }
                        } else {
                            centerSamples = [];
                            if (status) status.textContent = 'Face the camera directly and center your face before starting the head movement.';
                        }
                    } else {
                        const turnDelta = turn - centerTurn;
                        if (!firstTurnDetected) {
                            if (Math.abs(turnDelta) >= turnThreshold) {
                                firstTurnDirection = Math.sign(turnDelta);
                                firstTurnDetected = true;
                                if (status) status.textContent = 'Good. Now turn slightly to the other side.';
                            } else if (status) {
                                status.textContent = 'Look slightly left, then slightly right.';
                            }
                        } else if (!oppositeTurnDetected) {
                            if (turnDelta * firstTurnDirection <= -turnThreshold) {
                                oppositeTurnDetected = true;
                                centeredReturnFrames = 0;
                                if (status) status.textContent = 'Now look straight at the camera and hold still.';
                            } else if (status) {
                                status.textContent = 'Turn slightly to the other side.';
                            }
                        } else if (Math.abs(turnDelta) <= 0.07) {
                            centeredReturnFrames++;
                            if (centeredReturnFrames >= 5) {
                                if (status) status.textContent = 'Centered. Capturing your face...';
                                break;
                            }
                        } else {
                            centeredReturnFrames = 0;
                            if (status) status.textContent = 'Return your face to the center and look straight at the camera.';
                        }
                    }
                } else if (status) {
                    centerSamples = [];
                    centeredReturnFrames = 0;
                    status.textContent = 'Center your face in the camera.';
                }

                await new Promise((resolve) => window.setTimeout(resolve, 180));
            }

            if (!oppositeTurnDetected || centeredReturnFrames < 5) {
                throw new Error('Face check timed out. Look straight, turn slightly left and right, then return to the center.');
            }
            if (!video.videoWidth || !video.videoHeight) {
                throw new Error('The camera image was unavailable. Please start verification again.');
            }

            const scale = Math.min(1, 1600 / Math.max(video.videoWidth, video.videoHeight));
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(video.videoWidth * scale));
            canvas.height = Math.max(1, Math.round(video.videoHeight * scale));
            const context = canvas.getContext('2d');
            if (!context) throw new Error('Image processing is unavailable. Please start verification again.');
            context.drawImage(video, 0, 0, canvas.width, canvas.height);
            setImage('face_image', canvas.toDataURL('image/jpeg', 0.84));
        };

        const updateIdTypeScan = () => {
            const selectedKey = idTypeKey(idTypeSelect && idTypeSelect.value);
            const detected = ['front', 'back'].reduce((result, side) => {
                if (idTexts[side] === null && !idScanErrors[side]) {
                    result[side] = null;
                } else {
                    result[side] = detectIdType(idTexts[side], selectedKey) || 'unclear';
                }
                return result;
            }, {});
            if (idTypeScanInput) idTypeScanInput.value = JSON.stringify(detected);
            if (!idTypeScanStatus) return;
            if (!selectedKey) {
                idTypeScanStatus.textContent = 'Select your ID type to compare it with the scanned text.';
                idTypeScanStatus.dataset.scanState = 'pending';
                return;
            }
            const hasMismatch = [detected.front, detected.back]
                .some((value) => value && value !== selectedKey && value !== 'unclear');
            const hasUnclearSide = [detected.front, detected.back].includes('unclear')
                || [detected.front, detected.back].includes(null);
            if (hasMismatch) {
                idTypeScanStatus.textContent = `The scan may not match the selected ID type. Registration can continue; an admin will review the photos.`;
                idTypeScanStatus.dataset.scanState = 'warning';
            } else if (hasUnclearSide && (detected.front || detected.back)) {
                idTypeScanStatus.textContent = 'The scan could not identify the ID type on both sides. Registration can continue, but an admin must review the photos.';
                idTypeScanStatus.dataset.scanState = 'warning';
            } else if (detected.front === selectedKey || detected.back === selectedKey) {
                const side = detected.front === selectedKey && detected.back === selectedKey
                    ? 'front and back'
                    : detected.front === selectedKey ? 'front' : 'back';
                idTypeScanStatus.textContent = `OCR suggests the selected ID type matches the ${side}. Admin will still review the photos.`;
                idTypeScanStatus.dataset.scanState = 'match';
            } else {
                idTypeScanStatus.textContent = 'ID type scan will appear after the front or back photo is scanned.';
                idTypeScanStatus.dataset.scanState = 'pending';
            }
        };

        const readIdText = async (side, image) => {
            const revision = ++ocrRevisions[side];
            idTexts[side] = null;
            idScanErrors[side] = false;
            updateIdTypeScan();
            if (side === 'front' && ocrStatus) ocrStatus.textContent = 'Reading the ID in your browser...';
            const profileStatus = form.querySelector('[data-id-profile-status]');
            if (profileStatus) profileStatus.textContent = `Reading the ID ${side} and filling in details the scan can recognize...`;
            try {
                const worker = await loadOcrWorker();
                const result = await worker.recognize(image);
                if (revision !== ocrRevisions[side]) return;
                const confidentLines = (result.data.lines || [])
                    .filter((line) => Number.isFinite(line.confidence) && line.confidence >= 75)
                    .map((line) => line.text || '')
                    .filter(Boolean);
                const text = confidentLines.join('\n');
                idTexts[side] = text;
                idOcrProfiles[side] = idProfileFromOcr(text);
                if (side === 'front' && ocrStatus) {
                    ocrStatus.textContent = text
                        ? 'ID text scanned. Review the suggested name and details below.'
                        : 'The ID text was unclear, so no details were filled in. Enter them manually or upload a clearer photo.';
                }
                refreshIdProfileSuggestions();
                updateIdTypeScan();
            } catch (error) {
                if (revision !== ocrRevisions[side]) return;
                idScanErrors[side] = true;
                idOcrProfiles[side] = {};
                if (side === 'front' && ocrStatus) {
                    ocrStatus.textContent = error.message || 'Could not read the ID. Enter your name manually.';
                }
                refreshIdProfileSuggestions();
                updateIdTypeScan();
            }
        };

        const setImage = (name, dataUrl) => {
            const field = form.querySelector(`[data-image-value="${name}"]`);
            const preview = form.querySelector(`[data-preview="${name}"]`);
            if (!field || !preview) return;
            invalidateImageInput(name);
            field.value = dataUrl;
            preview.src = dataUrl;
            preview.hidden = false;
            if (name === 'id_front_image' || name === 'id_back_image') {
                const side = name === 'id_front_image' ? 'front' : 'back';
                const retakeButton = form.querySelector(`[data-id-image-retake="${side}"]`);
                const removeButton = form.querySelector(`[data-id-image-remove="${side}"]`);
                setButtonVisible(retakeButton, true);
                setButtonVisible(removeButton, true);
            }
            if (status) status.textContent = 'Image ready.';
            if (name === 'face_image') {
                stopIdCameras();
                stopCamera();
                setButtonVisible(faceRetakeButton, true);
                analyzeFace(preview);
            }
            if (name === 'id_front_image') {
                stopIdCamera('front');
                idOcrTasks.front = readIdText('front', preview);
            }
            if (name === 'id_back_image') {
                stopIdCamera('back');
                idOcrTasks.back = readIdText('back', preview);
            }
        };

        if (idTypeSelect) idTypeSelect.addEventListener('change', updateIdTypeScan);

        form.querySelectorAll('[data-id-camera-start]').forEach((button) => {
            button.addEventListener('click', async () => {
                const side = button.dataset.idCameraStart;
                const idVideo = form.querySelector(`[data-id-camera-video="${side}"]`);
                const idTakeButton = form.querySelector(`[data-id-camera-take="${side}"]`);
                const cameraStatus = form.querySelector(`[data-id-camera-status="${side}"]`);
                if (!idVideo || !idTakeButton || cameraStarting) return;
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    if (cameraStatus) cameraStatus.textContent = 'Camera access is unavailable. Upload a clear photo instead.';
                    return;
                }
                cameraStarting = true;
                button.disabled = true;
                invalidateImageInput(side === 'front' ? 'id_front_image' : 'id_back_image');
                stopCamera();
                stopIdCameras();
                try {
                    idCameraStreams[side] = await navigator.mediaDevices.getUserMedia({
                        audio: false,
                        video: { facingMode: { ideal: 'environment' } }
                    });
                    idVideo.srcObject = idCameraStreams[side];
                    idVideo.hidden = false;
                    await idVideo.play();
                    setButtonVisible(idTakeButton, true);
                    if (cameraStatus) cameraStatus.textContent = `Center the ID ${side} in the frame, then capture.`;
                } catch (error) {
                    stopIdCamera(side);
                    if (cameraStatus) cameraStatus.textContent = cameraErrorMessage(error);
                } finally {
                    cameraStarting = false;
                    button.disabled = false;
                }
            });
        });

        form.querySelectorAll('[data-id-camera-take]').forEach((button) => {
            button.addEventListener('click', () => {
                const side = button.dataset.idCameraTake;
                if (!idCameraStreams[side]) return;
                button.disabled = true;
                captureIdImage(side);
                button.disabled = false;
            });
        });

        form.querySelectorAll('[data-id-image-retake]').forEach((button) => {
            button.addEventListener('click', () => {
                const side = button.dataset.idImageRetake;
                clearIdImage(side);
                const startButton = form.querySelector(`[data-id-camera-start="${side}"]`);
                if (startButton) startButton.click();
            });
        });

        form.querySelectorAll('[data-id-image-remove]').forEach((button) => {
            button.addEventListener('click', () => clearIdImage(button.dataset.idImageRemove));
        });

        if (faceRetakeButton) {
            faceRetakeButton.addEventListener('click', () => {
                clearCaptureImage('face_image', 'Selfie removed. Capture or upload a new one when ready.');
                if (startButton) startButton.click();
            });
        }

        form.querySelectorAll('[data-image-input]').forEach((input) => {
            input.addEventListener('change', () => {
                const file = input.files && input.files[0];
                const target = input.dataset.imageInput;
                if (!file) return;
                const revision = (imageInputRevisions.get(input) || 0) + 1;
                imageInputRevisions.set(input, revision);
                if (!['image/jpeg', 'image/png'].includes(file.type)) {
                    clearCaptureImage(target, 'The previous photo was cleared because the selected file is not a JPEG or PNG.');
                    if (status) status.textContent = 'Choose a JPEG or PNG image.';
                    input.value = '';
                    return;
                }
                if (file.size > 8 * 1024 * 1024) {
                    clearCaptureImage(target, 'The previous photo was cleared because the selected file is too large.');
                    if (status) status.textContent = 'Choose an image smaller than 8 MB.';
                    input.value = '';
                    return;
                }

                if (target === 'face_image') {
                    clearCaptureImage(target, 'Live face verification requires a webcam capture. A still photo is not accepted for sign-in.');
                    if (status) status.textContent = 'Use the camera, center your face, look slightly left and right, then return to center.';
                    input.value = '';
                    return;
                }

                const reader = new FileReader();
                reader.onerror = () => {
                    if (imageInputRevisions.get(input) !== revision) return;
                    clearCaptureImage(target, 'The previous photo was cleared because the selected file could not be read.');
                    if (status) status.textContent = 'The selected image could not be read.';
                };
                reader.onload = () => {
                    if (imageInputRevisions.get(input) !== revision) return;
                    const image = new Image();
                    image.onerror = () => {
                        if (imageInputRevisions.get(input) !== revision) return;
                        clearCaptureImage(target, 'The previous photo was cleared because the selected image could not be opened.');
                        if (status) status.textContent = 'The selected image could not be opened.';
                    };
                    image.onload = () => {
                        if (imageInputRevisions.get(input) !== revision) return;
                        const scale = Math.min(1, 1600 / Math.max(image.width, image.height));
                        const canvas = document.createElement('canvas');
                        canvas.width = Math.max(1, Math.round(image.width * scale));
                        canvas.height = Math.max(1, Math.round(image.height * scale));
                        const context = canvas.getContext('2d');
                        if (!context) {
                            clearCaptureImage(target, 'The previous photo was cleared because image processing is unavailable.');
                            if (status) status.textContent = 'Image processing is not available in this browser.';
                            return;
                        }
                        try {
                            context.fillStyle = '#ffffff';
                            context.fillRect(0, 0, canvas.width, canvas.height);
                            context.drawImage(image, 0, 0, canvas.width, canvas.height);
                            setImage(target, canvas.toDataURL('image/jpeg', 0.84));
                        } catch (error) {
                            clearCaptureImage(target, 'The previous photo was cleared because the new photo could not be processed.');
                            if (status) status.textContent = error.message || 'The selected image could not be processed.';
                        }
                    };
                    image.src = reader.result;
                };
                reader.readAsDataURL(file);
            });
        });

        if (startButton && video) {
            startButton.addEventListener('click', async () => {
                if (cameraStarting || liveCheckRunning) return;
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    if (status) status.textContent = 'Camera access is unavailable. Live face verification requires a webcam.';
                    return;
                }
                cameraStarting = true;
                startButton.disabled = true;
                clearCaptureImage('face_image');
                try {
                    stopIdCameras();
                    stream = await navigator.mediaDevices.getUserMedia({
                        audio: false,
                        video: { facingMode: 'user' }
                    });
                    video.srcObject = stream;
                    video.hidden = false;
                    await video.play();
                    liveCheckRunning = true;
                    if (status) status.textContent = 'Verification started. Blink once or turn your head slightly...';
                    await runLiveFaceCheck();
                } catch (error) {
                    stopCamera();
                    if (status) status.textContent = error.name === 'Error'
                        ? error.message
                        : cameraErrorMessage(error);
                    if (faceStatus && error.message) faceStatus.textContent = error.message;
                } finally {
                    liveCheckRunning = false;
                    cameraStarting = false;
                    startButton.disabled = false;
                }
            });
        }

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            for (let index = 0; index < registrationSteps.length; index++) {
                if (!validateRegistrationStep(index, false)) {
                    showRegistrationStep(index);
                    validateRegistrationStep(index);
                    return;
                }
            }
            const missing = Array.from(form.querySelectorAll('[data-required-image]'))
                .some((input) => input.value === '');
            if (missing) {
                if (status) status.textContent = 'Add every required photo before continuing.';
                return;
            }
            if (faceDescriptor) {
                await faceTask;
                if (!faceDescriptor.value) {
                    if (faceStatus && !faceStatus.textContent) {
                        faceStatus.textContent = 'Complete the face scan before continuing.';
                    }
                    return;
                }
            }
            await Promise.all([idOcrTasks.front, idOcrTasks.back]);
            stopIdCameras();
            stopCamera();
            form.submit();
        });
        window.addEventListener('pagehide', () => {
            stopCamera();
            stopIdCameras();
        }, { once: true });
    });
})();
