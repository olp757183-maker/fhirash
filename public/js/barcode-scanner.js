/**
 * Fihristak unified offline barcode scanner (Code 128-B).
 * Single canonical runtime asset source in public/js/:
 *   1. Native BarcodeDetector (when available)
 *   2. public/js/zxing.min.js (primary JS decoder)
 *   3. public/js/quagga.min.js (fallback JS decoder)
 */
(function () {
  'use strict';

  const MAX_CANVAS_WIDTH = 1000;

  let stream = null;
  let timer = null;
  let busy = false;
  let libsPromise = null;
  let activeOpts = null;
  let scanCompleted = false;
  let pendingCode = null;
  let streamToken = 0;

  let zxingReader = null;
  let zxingCode128Reader = null;
  let zxingHints = null;
  let nativeDetector = null;
  let audioCtx = null;

  const sourceCanvas = document.createElement('canvas');
  const workCanvas = document.createElement('canvas');
  const grayCanvas = document.createElement('canvas');
  const mirrorCanvas = document.createElement('canvas');
  const mirrorGrayCanvas = document.createElement('canvas');
  const cropCanvas = document.createElement('canvas');
  const cropGrayCanvas = document.createElement('canvas');

  function jsBase() {
    const meta = document.querySelector('meta[name="js-base"]');
    const base = meta ? meta.getAttribute('content') : '/js';
    return base.replace(/\/+$/, '');
  }

  function setStatus(message, isError) {
    const status = document.getElementById('camStatus');
    if (!status) return;
    status.textContent = message;
    status.style.color = isError ? '#b91c1c' : '';
  }

  function loadScript(src) {
    return new Promise((resolve, reject) => {
      const existing = document.querySelector('script[data-loaded-src="' + src + '"]');
      if (existing) {
        resolve();
        return;
      }
      const script = document.createElement('script');
      script.src = src;
      script.async = true;
      script.onload = () => {
        script.setAttribute('data-loaded-src', src);
        resolve();
      };
      script.onerror = () => {
        const err = new Error('تعذّر تحميل الملف المحلي: ' + src);
        console.error('[FihristakScanner]', err);
        reject(err);
      };
      document.head.appendChild(script);
    });
  }

  function initZXing() {
    if (!window.ZXing) {
      throw new Error('كائن window.ZXing غير متاح بعد تحميل zxing.min.js.');
    }
    if (zxingReader && zxingCode128Reader && zxingHints) return;

    const hints = new Map();
    hints.set(window.ZXing.DecodeHintType.TRY_HARDER, true);
    hints.set(window.ZXing.DecodeHintType.POSSIBLE_FORMATS, [
      window.ZXing.BarcodeFormat.CODE_128
    ]);

    zxingHints = hints;
    zxingReader = new window.ZXing.MultiFormatReader();
    zxingReader.setHints(hints);
    zxingCode128Reader = new window.ZXing.Code128Reader();
  }

  async function ensureLibs() {
    if (libsPromise) return libsPromise;
    const base = jsBase();
    libsPromise = Promise.all([
      window.ZXing ? Promise.resolve() : loadScript(base + '/zxing.min.js'),
      window.Quagga ? Promise.resolve() : loadScript(base + '/quagga.min.js')
    ]).then(() => {
      const errors = [];

      if (window.ZXing) {
        try {
          initZXing();
        } catch (err) {
          console.error('[FihristakScanner][ZXing Init]', err);
          errors.push('ZXing: ' + (err && err.message ? err.message : String(err)));
        }
      } else {
        const err = new Error('مكتبة zxing.min.js لم تصدّر window.ZXing.');
        console.error('[FihristakScanner][ZXing Missing]', err);
        errors.push(err.message);
      }

      if (!window.Quagga || typeof window.Quagga.decodeSingle !== 'function') {
        const err = new Error('مكتبة quagga.min.js لم تصدّر window.Quagga.decodeSingle.');
        console.error('[FihristakScanner][Quagga Missing]', err);
        errors.push(err.message);
      }

      if (!zxingReader && (!window.Quagga || typeof window.Quagga.decodeSingle !== 'function')) {
        throw new Error(errors.join(' | '));
      }

      if ('BarcodeDetector' in window && !nativeDetector) {
        try {
          nativeDetector = new BarcodeDetector({ formats: ['code_128'] });
        } catch (err) {
          console.error('[FihristakScanner][BarcodeDetector Init]', err);
          nativeDetector = null;
        }
      }
    }).catch((err) => {
      libsPromise = null;
      throw err;
    });

    return libsPromise;
  }

  function resizeToCanvas(source, srcW, srcH, dstCanvas, mirror) {
    const scale = srcW > MAX_CANVAS_WIDTH ? (MAX_CANVAS_WIDTH / srcW) : 1;
    const w = Math.max(1, Math.round(srcW * scale));
    const h = Math.max(1, Math.round(srcH * scale));
    dstCanvas.width = w;
    dstCanvas.height = h;
    const ctx = dstCanvas.getContext('2d', { willReadFrequently: true });
    ctx.save();
    if (mirror) {
      ctx.translate(w, 0);
      ctx.scale(-1, 1);
    }
    ctx.drawImage(source, 0, 0, w, h);
    ctx.restore();
    return dstCanvas;
  }

  function toHighContrastGrayscale(srcCanvas, dstCanvas) {
    const w = srcCanvas.width;
    const h = srcCanvas.height;
    dstCanvas.width = w;
    dstCanvas.height = h;
    const srcCtx = srcCanvas.getContext('2d', { willReadFrequently: true });
    const dstCtx = dstCanvas.getContext('2d', { willReadFrequently: true });
    const imgData = srcCtx.getImageData(0, 0, w, h);
    const data = imgData.data;
    const pixelCount = w * h;
    const gray = new Uint8ClampedArray(pixelCount);

    let min = 255;
    let max = 0;
    let sum = 0;

    for (let i = 0, p = 0; i < data.length; i += 4, p++) {
      const lum = Math.round(0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2]);
      gray[p] = lum;
      if (lum < min) min = lum;
      if (lum > max) max = lum;
      sum += lum;
    }

    const range = Math.max(1, max - min);
    const mean = sum / Math.max(1, pixelCount);
    const pivot = ((mean - min) * 255) / range;

    for (let i = 0, p = 0; i < data.length; i += 4, p++) {
      const normalized = ((gray[p] - min) * 255) / range;
      let contrasted = (normalized - pivot) * 1.85 + 128;
      if (contrasted < 0) contrasted = 0;
      else if (contrasted > 255) contrasted = 255;
      const v = contrasted | 0;
      data[i] = v;
      data[i + 1] = v;
      data[i + 2] = v;
      data[i + 3] = 255;
    }

    dstCtx.putImageData(imgData, 0, 0);
    return dstCanvas;
  }

  function buildCroppedBand(srcCanvas, dstCanvas) {
    const w = Math.max(1, Math.round(srcCanvas.width * 0.84));
    const h = Math.max(1, Math.round(srcCanvas.height * 0.55));
    const sx = Math.round((srcCanvas.width - w) / 2);
    const sy = Math.round((srcCanvas.height - h) / 2);
    dstCanvas.width = w;
    dstCanvas.height = h;
    const ctx = dstCanvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(srcCanvas, sx, sy, w, h, 0, 0, w, h);
    return dstCanvas;
  }

  function isZXingExpectedNotFound(err) {
    if (!err) return true;
    const Z = window.ZXing;
    if (Z) {
      if (Z.NotFoundException && err instanceof Z.NotFoundException) return true;
      if (Z.ChecksumException && err instanceof Z.ChecksumException) return true;
      if (Z.FormatException && err instanceof Z.FormatException) return true;
      if (Z.ReaderException && err instanceof Z.ReaderException) return true;
    }
    const name = err.name || (err.constructor && err.constructor.name) || '';
    const msg = String(err.message || '');
    return name === 'NotFoundException'
      || name === 'ChecksumException'
      || name === 'FormatException'
      || name === 'N'
      || name === 'l'
      || name === 'm'
      || msg.indexOf('No MultiFormat Readers were able to detect the code') !== -1;
  }

  function tryZXingOnCanvas(canvas) {
    if (!window.ZXing || (!zxingReader && !zxingCode128Reader)) return null;

    const src = new window.ZXing.HTMLCanvasElementLuminanceSource(canvas);
    const binarizers = [
      new window.ZXing.GlobalHistogramBinarizer(src),
      new window.ZXing.HybridBinarizer(src)
    ];

    for (const bin of binarizers) {
      const bmp = new window.ZXing.BinaryBitmap(bin);
      const reader = zxingCode128Reader || zxingReader;
      if (!reader) break;
      try {
        // MultiFormatReader requires passing hints explicitly when hints were configured,
        // and Code128Reader reads TRY_HARDER directly from zxingHints without MultiFormatReader warning noise.
        const res = reader.decode(bmp, zxingHints);
        if (res && res.getText()) return res.getText().trim();
      } catch (err) {
        if (!isZXingExpectedNotFound(err)) {
          console.error('[FihristakScanner][ZXing]', err);
          throw err;
        }
      } finally {
        reader.reset();
      }
    }

    return null;
  }

  function tryQuaggaOnCanvas(canvas) {
    if (!window.Quagga || typeof window.Quagga.decodeSingle !== 'function') {
      return Promise.resolve(null);
    }

    const canvasDataUrl = canvas.toDataURL('image/png');
    return new Promise((resolve, reject) => {
      let settled = false;
      const done = (val) => {
        if (settled) return;
        settled = true;
        resolve(val);
      };

      const maybePromise = window.Quagga.decodeSingle({
        src: canvasDataUrl,
        numOfWorkers: 0,
        locate: true,
        inputStream: { size: 800 },
        decoder: {
          readers: ['code_128_reader'],
          multiple: false
        }
      }, (result) => {
        const code = result && result.codeResult && result.codeResult.code
          ? String(result.codeResult.code).trim()
          : null;
        done(code || null);
      });

      if (maybePromise && typeof maybePromise.catch === 'function') {
        maybePromise.catch((err) => {
          if (settled) return;
          settled = true;
          console.error('[FihristakScanner][Quagga.decodeSingle]', err);
          reject(err);
        });
      }
    });
  }

  async function tryBothEnginesOnCanvas(canvas) {
    if (nativeDetector) {
      try {
        const codes = await nativeDetector.detect(canvas);
        if (codes && codes.length > 0 && codes[0].rawValue) {
          return String(codes[0].rawValue).trim();
        }
      } catch (err) {
        console.error('[FihristakScanner][BarcodeDetector]', err);
      }
    }

    const zCode = tryZXingOnCanvas(canvas);
    if (zCode) return zCode;

    const qCode = await tryQuaggaOnCanvas(canvas);
    if (qCode) return qCode;

    return null;
  }

  async function decodeCanvas(inputCanvas, isLive) {
    const resized = resizeToCanvas(inputCanvas, inputCanvas.width, inputCanvas.height, workCanvas, false);

    // 1. Full Frame first (before any cropping)
    let code = await tryBothEnginesOnCanvas(resized);
    if (code) return code;

    // 2. Full Frame High-Contrast Grayscale
    toHighContrastGrayscale(resized, grayCanvas);
    code = await tryBothEnginesOnCanvas(grayCanvas);
    if (code) return code;

    // 3. Mirroring fallback (especially for laptop front webcams)
    if (isLive) {
      resizeToCanvas(resized, resized.width, resized.height, mirrorCanvas, true);
      code = await tryBothEnginesOnCanvas(mirrorCanvas);
      if (code) return code;

      toHighContrastGrayscale(mirrorCanvas, mirrorGrayCanvas);
      code = await tryBothEnginesOnCanvas(mirrorGrayCanvas);
      if (code) return code;
    }

    // 4. Secondary center band crop fallback (strictly after full frame passes)
    const cropped = buildCroppedBand(resized, cropCanvas);
    code = await tryBothEnginesOnCanvas(cropped);
    if (code) return code;

    toHighContrastGrayscale(cropped, cropGrayCanvas);
    code = await tryBothEnginesOnCanvas(cropGrayCanvas);
    if (code) return code;

    return null;
  }

  function playBeep() {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) return;
    try {
      if (!audioCtx) audioCtx = new AudioCtx();
      if (audioCtx.state === 'suspended') {
        audioCtx.resume().catch((err) => console.error('[FihristakScanner][Audio resume]', err));
      }
      const osc = audioCtx.createOscillator();
      const gain = audioCtx.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(1046.5, audioCtx.currentTime);
      gain.gain.setValueAtTime(0.08, audioCtx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.12);
      osc.connect(gain);
      gain.connect(audioCtx.destination);
      osc.start();
      osc.stop(audioCtx.currentTime + 0.13);
    } catch (err) {
      console.error('[FihristakScanner][Beep]', err);
    }
  }

  async function lookupBarcodeInfo(code) {
    const meta = document.querySelector('meta[name="barcode-lookup-url"]');
    const url = meta ? meta.getAttribute('content') : '';
    if (!url) return null;
    try {
      const res = await fetch(url + '?code=' + encodeURIComponent(code), {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      });
      if (!res.ok) return null;
      return await res.json();
    } catch (err) {
      console.error('[FihristakScanner][Lookup]', err);
      return null;
    }
  }

  function hideConfirmBox() {
    pendingCode = null;
    const box = document.getElementById('camConfirmBox');
    if (box) box.style.display = 'none';
  }

  function applyScannedCode(code) {
    const opts = activeOpts;
    if (!opts) return;
    const target = document.getElementById(opts.inputId);
    if (!target) {
      close();
      return;
    }

    close();

    target.value = code;
    target.dispatchEvent(new Event('input', { bubbles: true }));
    target.dispatchEvent(new Event('change', { bubbles: true }));

    if (opts.autoSubmit) {
      if (typeof opts.canAutoSubmit === 'function' && !opts.canAutoSubmit()) {
        if (typeof opts.onPending === 'function') {
          opts.onPending(code, target);
        } else {
          const nextEl = opts.nextId ? document.getElementById(opts.nextId) : null;
          if (nextEl) nextEl.focus(); else target.focus();
        }
        return;
      }
      const form = target.form;
      if (form) {
        if (typeof form.requestSubmit === 'function') {
          form.requestSubmit();
        } else {
          form.submit();
        }
        return;
      }
    }

    const nextEl = opts.nextId ? document.getElementById(opts.nextId) : null;
    if (nextEl) nextEl.focus(); else target.focus();
  }

  async function finishScan(code) {
    if (scanCompleted) return;
    const opts = activeOpts;
    if (!opts) return;
    const target = document.getElementById(opts.inputId);
    if (!target) {
      close();
      return;
    }

    scanCompleted = true;
    playBeep();
    stopStream();

    const box = document.getElementById('camConfirmBox');
    const titleEl = document.getElementById('camBookTitle');
    const codeEl = document.getElementById('camBookCode');
    const statusEl = document.getElementById('camBookStatus');
    const confirmBtn = document.getElementById('camConfirmBtn');

    if (!box || !titleEl || !codeEl || !statusEl) {
      applyScannedCode(code);
      return;
    }

    pendingCode = code;
    titleEl.textContent = 'جارٍ التحقق من عنوان الكتاب…';
    codeEl.textContent = code;
    statusEl.textContent = '—';
    box.style.display = 'block';
    setStatus('تمت قراءة الرمز. تأكد من عنوان الكتاب قبل الإرسال:', false);

    const info = await lookupBarcodeInfo(code);
    if (pendingCode !== code) return;

    if (info && info.found) {
      titleEl.textContent = info.title + (info.internal_only ? ' (داخلي فقط)' : '');
      codeEl.textContent = info.barcode || code;
      statusEl.textContent = info.status_label || '—';
    } else {
      titleEl.textContent = (info && info.message) ? info.message : 'رمز غير مطابق لعنوان مسجّل';
      codeEl.textContent = code;
      statusEl.textContent = 'غير معروف';
    }
    if (confirmBtn) confirmBtn.focus();
  }

  function confirmPending() {
    if (!pendingCode) return;
    const code = pendingCode;
    hideConfirmBox();
    applyScannedCode(code);
  }

  function retryScan() {
    scanCompleted = false;
    hideConfirmBox();
    const fileInput = document.getElementById('camFileInput');
    if (fileInput) fileInput.value = '';
    startCamera(null);
  }

  function stopStream() {
    streamToken += 1;
    if (timer) {
      clearInterval(timer);
      timer = null;
    }
    if (stream) {
      stream.getTracks().forEach((track) => track.stop());
      stream = null;
    }
    busy = false;
    const video = document.getElementById('camVideo');
    if (video) video.srcObject = null;
  }

  function close() {
    stopStream();
    hideConfirmBox();
    activeOpts = null;
    const modal = document.getElementById('cameraModal');
    if (modal) modal.classList.remove('open');
  }

  async function populateCameras(selectEl, currentDeviceId) {
    if (!selectEl || !navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
    try {
      const devices = (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === 'videoinput');
      if (devices.length <= 1) {
        selectEl.style.display = 'none';
        return;
      }
      selectEl.innerHTML = '';
      devices.forEach((d, idx) => {
        const opt = document.createElement('option');
        opt.value = d.deviceId;
        opt.textContent = d.label || ('كاميرا ' + (idx + 1));
        if (currentDeviceId && d.deviceId === currentDeviceId) opt.selected = true;
        selectEl.appendChild(opt);
      });
      selectEl.style.display = 'block';
    } catch (err) {
      console.error('[FihristakScanner][enumerateDevices]', err);
    }
  }

  async function startCamera(deviceId) {
    const video = document.getElementById('camVideo');
    const camSelect = document.getElementById('camSelect');
    if (!video || !document.getElementById('camStatus')) return;

    stopStream();
    const myToken = streamToken;

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      setStatus('المتصفح أو الاتصال الحالي لا يسمح بتشغيل الكاميرا (يتطلب localhost أو HTTPS). يمكنك رفع صورة باركود أو إدخال الرقم يدويًا.', true);
      return;
    }

    setStatus('جارٍ تهيئة محركات القراءة والكاميرا…', false);
    try {
      await ensureLibs();
      if (myToken !== streamToken || !activeOpts || scanCompleted) return;
      const videoConstraint = deviceId
        ? { deviceId: { exact: deviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }
        : { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } };

      const candidateStream = await navigator.mediaDevices.getUserMedia({ video: videoConstraint, audio: false });
      if (myToken !== streamToken || !activeOpts || scanCompleted) {
        candidateStream.getTracks().forEach((track) => track.stop());
        return;
      }
      stream = candidateStream;
      video.srcObject = stream;
      await video.play();
      if (myToken !== streamToken || !activeOpts || scanCompleted) return;

      const track = stream.getVideoTracks()[0];
      const activeDeviceId = track && track.getSettings ? track.getSettings().deviceId : deviceId;
      await populateCameras(camSelect, activeDeviceId);
      if (myToken !== streamToken || !activeOpts || scanCompleted) return;

      setStatus('جارٍ الفحص… وجّه باركود النسخة أمام الكاميرا.', false);
      timer = setInterval(async () => {
        if (busy || scanCompleted || !stream || video.readyState < 2 || !video.videoWidth) return;
        busy = true;
        try {
          sourceCanvas.width = video.videoWidth;
          sourceCanvas.height = video.videoHeight;
          const ctx = sourceCanvas.getContext('2d', { willReadFrequently: true });
          ctx.drawImage(video, 0, 0, sourceCanvas.width, sourceCanvas.height);
          const code = await decodeCanvas(sourceCanvas, true);
          if (code && !scanCompleted) {
            setStatus('تمت قراءة الباركود: ' + code, false);
            finishScan(code);
          }
        } catch (err) {
          console.error('[FihristakScanner][Live Scan Error]', err);
          setStatus('حدث خطأ تقني أثناء الفحص: ' + (err && err.message ? err.message : String(err)), true);
        } finally {
          busy = false;
        }
      }, 240);
    } catch (err) {
      console.error('[FihristakScanner][Camera Init Error]', err);
      const reason = err && err.message ? err.message : String(err);
      setStatus('تعذّر تشغيل الكاميرا أو محرك القراءة (' + reason + '). تأكد من الأذونات أو اختر صورة باركود أدناه.', true);
    }
  }

  async function decodeImageFile(file) {
    if (!file || !document.getElementById('camStatus')) return;
    // Stop live video loop before using Quagga.decodeSingle (which uses global event bus) and shared canvases
    stopStream();
    setStatus('جارٍ الفحص… تحليل الصورة واستخراج باركود Code 128…', false);
    try {
      await ensureLibs();
      const img = new Image();
      const url = URL.createObjectURL(file);
      try {
        await new Promise((resolve, reject) => {
          img.onload = resolve;
          img.onerror = () => reject(new Error('ملف الصورة غير صالح أو تعذّر تحميله.'));
          img.src = url;
        });
      } finally {
        URL.revokeObjectURL(url);
      }

      const rawW = img.naturalWidth || img.width;
      const rawH = img.naturalHeight || img.height;
      if (!rawW || !rawH) {
        throw new Error('أبعاد الصورة غير صالحة (0×0).');
      }

      resizeToCanvas(img, rawW, rawH, sourceCanvas, false);
      const code = await decodeCanvas(sourceCanvas, false);
      if (code) {
        setStatus('تمت قراءة الباركود: ' + code, false);
        finishScan(code);
      } else {
        console.warn('[FihristakScanner] No Code 128 barcode detected in image (' + rawW + 'x' + rawH + ' -> ' + workCanvas.width + 'x' + workCanvas.height + ').');
        setStatus('لم يتم التعرف على باركود Code 128 واضح في الصورة؛ جرّب صورة أقرب وأوضح أو أدخل الرقم يدويًا.', true);
      }
    } catch (err) {
      console.error('[FihristakScanner][Image Decode Error]', err);
      const reason = err && err.message ? err.message : String(err);
      setStatus('فشل فحص الصورة تقنيًا: ' + reason, true);
    }
  }

  function open(inputId, nextId, opts) {
    const modal = document.getElementById('cameraModal');
    const target = document.getElementById(inputId);
    const fileInput = document.getElementById('camFileInput');
    if (!modal || !target) return;
    if (fileInput) fileInput.value = '';
    scanCompleted = false;
    hideConfirmBox();
    activeOpts = Object.assign({ inputId: inputId, nextId: nextId || null, autoSubmit: false }, opts || {});
    modal.classList.add('open');
    startCamera(null);
  }

  window.FihristakScanner = {
    open: open,
    close: close,
    confirmPending: confirmPending,
    retryScan: retryScan,
    switchCamera: (deviceId) => startCamera(deviceId),
    decodeImageFile: decodeImageFile,
    decodeCanvas: decodeCanvas,
    resizeToCanvas: resizeToCanvas,
    toHighContrastGrayscale: toHighContrastGrayscale,
    ensureLibs: ensureLibs
  };
  window.openCameraScanner = open;
  window.closeCameraScanner = close;
})();
