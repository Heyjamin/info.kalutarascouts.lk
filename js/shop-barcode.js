/**
 * Shop / GRN / Inventory barcode adapters.
 * Default: HID keyboard-wedge (rapid keystroke burst + Enter).
 * Optional stubs: webserial, camera/jsQR.
 */
(function (global) {
  'use strict';

  function WedgeAdapter(opts) {
    this.onScan = opts.onScan || function () {};
    this.maxGapMs = opts.maxGapMs || 50;
    this.minLen = opts.minLen || 3;
    this._buf = '';
    this._last = 0;
    this._bound = this._onKey.bind(this);
  }
  WedgeAdapter.prototype.start = function () {
    document.addEventListener('keydown', this._bound, true);
  };
  WedgeAdapter.prototype.stop = function () {
    document.removeEventListener('keydown', this._bound, true);
  };
  WedgeAdapter.prototype._onKey = function (e) {
    if (e.ctrlKey || e.altKey || e.metaKey) return;
    var tag = (e.target && e.target.tagName) || '';
    var isTarget = e.target && e.target.getAttribute && e.target.getAttribute('data-barcode-target');
    var now = Date.now();
    if (e.key === 'Enter') {
      if (this._buf.length >= this.minLen && (now - this._last) <= this.maxGapMs * 3) {
        var code = this._buf;
        this._buf = '';
        e.preventDefault();
        this.onScan(code, { adapter: 'wedge' });
      } else {
        this._buf = '';
      }
      return;
    }
    if (e.key.length !== 1) return;
    // Allow typing slowly in normal fields unless marked as barcode target
    if (!isTarget && (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT')) {
      if ((now - this._last) > this.maxGapMs * 4) {
        this._buf = '';
      }
    }
    if (this._buf && (now - this._last) > this.maxGapMs * 4) {
      this._buf = '';
    }
    this._buf += e.key;
    this._last = now;
  };

  function WebSerialAdapter(opts) {
    this.onScan = opts.onScan || function () {};
  }
  WebSerialAdapter.prototype.start = function () {
    /* Stub: connect via navigator.serial when enabled. */
  };
  WebSerialAdapter.prototype.stop = function () {};

  function CameraJsQrAdapter(opts) {
    this.onScan = opts.onScan || function () {};
  }
  CameraJsQrAdapter.prototype.start = function () {
    /* Stub: attach video + jsQR loop when camera mode is selected. */
  };
  CameraJsQrAdapter.prototype.stop = function () {};

  var adapters = {
    wedge: WedgeAdapter,
    webserial: WebSerialAdapter,
    camera: CameraJsQrAdapter,
    jsqr: CameraJsQrAdapter
  };

  var active = null;

  function resolveMode(mode) {
    if (mode && adapters[mode]) return mode;
    try {
      var meta = document.querySelector('meta[name="shop-barcode-mode"]');
      if (meta && meta.content && adapters[meta.content]) return meta.content;
    } catch (e) {}
    return 'wedge';
  }

  global.ShopBarcodeAdapter = {
    wedge: WedgeAdapter,
    webserial: WebSerialAdapter,
    camera: CameraJsQrAdapter
  };

  global.ShopBarcode = {
    init: function (opts) {
      opts = opts || {};
      if (active && active.stop) active.stop();
      var mode = resolveMode(opts.mode);
      var Ctor = adapters[mode] || WedgeAdapter;
      active = new Ctor({
        onScan: opts.onScan || function () {},
        maxGapMs: opts.maxGapMs,
        minLen: opts.minLen
      });
      active.start();
      return active;
    },
    stop: function () {
      if (active && active.stop) active.stop();
      active = null;
    }
  };
})(typeof window !== 'undefined' ? window : this);
