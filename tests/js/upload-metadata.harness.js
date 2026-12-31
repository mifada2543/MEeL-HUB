/* reference build: MEeL-C6H9N3O3 [44ae879bf5a3c901] */
"use strict";

const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const root = path.join(__dirname, "..", "..");
const i18n = {
  js(key, fallback, params) {
    if (!params) return fallback;
    return String(fallback).replace(/\{(\w+)\}/g, (match, name) =>
      Object.prototype.hasOwnProperty.call(params, name) ? params[name] : match,
    );
  },
};

class MockFile {
  constructor(parts, name, options) {
    this.parts = (parts || []).map((part) => {
      if (typeof part === "string") return new Uint8Array(Buffer.from(part));
      if (ArrayBuffer.isView(part)) {
        return new Uint8Array(
          new Uint8Array(part.buffer, part.byteOffset, part.byteLength),
        );
      }
      if (part instanceof ArrayBuffer) return new Uint8Array(part);
      return new Uint8Array(0);
    });
    this.name = name;
    this.type = options && options.type ? options.type : "";
    this.size = this.parts.reduce((total, part) => total + part.byteLength, 0);
  }
}

class MockDataTransfer {
  constructor() {
    const files = [];
    this.items = { add: (file) => files.push(file) };
    Object.defineProperty(this, "files", { get: () => files });
  }
}

class MockFormData {
  constructor() {
    this.entries = [];
  }
  append(key, value) {
    this.entries.push([key, value]);
  }
}

function createElement(id) {
  return {
    id,
    value: "",
    files: [],
    textContent: "",
    innerHTML: "",
    disabled: false,
    src: "",
    style: {},
    addEventListener() {},
    classList: {
      add() {},
      remove() {},
    },
  };
}

function createEnv(page) {
  const elements = new Map();
  const getElement = (id) => {
    if (!elements.has(id)) elements.set(id, createElement(id));
    return elements.get(id);
  };
  const swalCalls = [];
  const fetchCalls = [];
  const urlCreated = [];
  const revoked = [];
  let fetchImpl = null;
  const document = {
    getElementById: getElement,
    querySelector(selector) {
      if (selector === 'input[name="csrf_token"]') return { value: "csrf-test" };
      return null;
    },
    createElement(tag) {
      return getElement(`created-${tag}-${elements.size}`);
    },
    head: { appendChild() {} },
  };
  const URL = {
    createObjectURL(file) {
      urlCreated.push(file);
      return `blob:mock/${urlCreated.length}`;
    },
    revokeObjectURL(url) {
      revoked.push(url);
    },
  };
  const sandbox = {
    console: { log() {}, warn() {}, error() {} },
    setTimeout,
    clearTimeout,
    document,
    Swal: {
      fire(options) {
        swalCalls.push(options);
        return Promise.resolve();
      },
    },
    FormData: MockFormData,
    DataTransfer: MockDataTransfer,
    File: MockFile,
    URL,
    atob(value) {
      return Buffer.from(String(value), "base64").toString("binary");
    },
    MEEL_I18N: i18n,
    meelPreviewImage(input, options) {
      if (options && typeof options.onManual === "function") options.onManual();
      const preview = document.getElementById(options.preview);
      preview.src = `manual:${input.files[0].name}`;
    },
    meelAlert() {},
    fetch(...args) {
      fetchCalls.push(args);
      if (typeof fetchImpl !== "function") {
        return Promise.reject(new TypeError("Unexpected fetch"));
      }
      return fetchImpl(...args);
    },
  };
  sandbox.window = sandbox;
  vm.createContext(sandbox);
  const file = path.join(
    root,
    "assets",
    "js",
    page === "music" ? "music/upload/upload.js" : "video/upload/upload.js",
  );
  vm.runInContext(fs.readFileSync(file, "utf8"), sandbox, { filename: file });
  return {
    sandbox,
    getElement,
    swalCalls,
    fetchCalls,
    urlCreated,
    revoked,
    setFetch(fn) {
      fetchImpl = fn;
    },
    run(name) {
      return vm.runInContext(`${name}()`, sandbox);
    },
  };
}

function jsonResponse(status, data) {
  return {
    status,
    async json() {
      return data;
    },
  };
}

async function testMusicServerMetadata() {
  const env = createEnv("music");
  const song = new MockFile([new Uint8Array([1, 2, 3])], "lagu.mp3", {
    type: "audio/mpeg",
  });
  env.getElement("audio-input").files = [song];
  env.setFetch(async () =>
    jsonResponse(200, {
      status: "success",
      title: "Judul Metadata",
      artist: "Artis Metadata",
      album: "Album Metadata",
      description: "Deskripsi\n\npanjang",
      cover: "iVBORw0KGgo=",
      cover_mime: "image/png",
    }),
  );
  await env.run("autoFillMetadata");
  assert.equal(env.fetchCalls.length, 1);
  assert.equal(env.fetchCalls[0][0], "../api/auto-metadata");
  assert.equal(env.fetchCalls[0][1].method, "POST");
  const form = env.fetchCalls[0][1].body;
  assert.equal(form.entries.find((entry) => entry[0] === "audio")[1], song);
  assert.equal(
    form.entries.find((entry) => entry[0] === "csrf_token")[1],
    "csrf-test",
  );
  assert.equal(env.getElement("f-title").value, "Judul Metadata");
  assert.equal(env.getElement("f-artist").value, "Artis Metadata");
  assert.equal(env.getElement("f-album").value, "Album Metadata");
  assert.equal(env.getElement("f-desc").value, "Deskripsi\n\npanjang");
  const coverFile = env.getElement("cover-input").files[0];
  assert.equal(coverFile.type, "image/png");
  assert.match(coverFile.name, /\.png$/);
  assert.deepEqual(Array.from(coverFile.parts[0]), [
    0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a,
  ]);
  assert.match(env.getElement("cover-preview").src, /^blob:mock\//);
  assert.equal(env.getElement("cover-label").textContent, "Cover dari metadata");
  assert.equal(env.getElement("btn-auto-meta").disabled, false);
  assert.match(env.getElement("btn-auto-meta").innerHTML, /Auto/);
  assert.equal(env.swalCalls.at(-1).title, "Metadata ditemukan!");
}

async function testMusicPreservesUserValuesAndManualCover() {
  const env = createEnv("music");
  env.getElement("f-title").value = "Judul Pengguna";
  const manualFile = new MockFile([new Uint8Array([9, 9])], "manual.png", {
    type: "image/png",
  });
  env.getElement("cover-input").files = [manualFile];
  env.sandbox.handleCoverFile(env.getElement("cover-input"));
  env.getElement("cover-label").textContent = "Cover Manual";
  const song = new MockFile([new Uint8Array([1])], "lagu.mp3", {
    type: "audio/mpeg",
  });
  env.getElement("audio-input").files = [song];
  env.setFetch(async () =>
    jsonResponse(200, {
      status: "success",
      title: "Judul Metadata",
      artist: "Artis Metadata",
      album: "",
      description: "",
      cover: "iVBORw0KGgo=",
      cover_mime: "image/png",
    }),
  );
  await env.run("autoFillMetadata");
  assert.equal(env.getElement("f-title").value, "Judul Pengguna");
  assert.equal(env.getElement("f-artist").value, "Artis Metadata");
  assert.equal(env.getElement("cover-input").files[0], manualFile);
  assert.equal(env.getElement("cover-preview").src, "manual:manual.png");
  assert.equal(env.getElement("cover-label").textContent, "Cover Manual");
  assert.equal(env.urlCreated.length, 0);
}

async function testMusicServerError() {
  const env = createEnv("music");
  env.getElement("audio-input").files = [
    new MockFile([new Uint8Array([1])], "rusak.mp3", { type: "audio/mpeg" }),
  ];
  env.setFetch(async () =>
    jsonResponse(429, {
      status: "error",
      message: "Terlalu banyak request. Coba lagi dalam 100 detik.",
    }),
  );
  await env.run("autoFillMetadata");
  assert.equal(env.fetchCalls.length, 1);
  assert.equal(env.swalCalls.at(-1).title, "Gagal");
  assert.equal(
    env.swalCalls.at(-1).text,
    "Terlalu banyak request. Coba lagi dalam 100 detik.",
  );
  assert.equal(env.getElement("btn-auto-meta").disabled, false);
}

async function testMusicInvalidResponse() {
  const env = createEnv("music");
  env.getElement("audio-input").files = [
    new MockFile([new Uint8Array([1])], "lagu.mp3", { type: "audio/mpeg" }),
  ];
  env.setFetch(async () => ({
    status: 500,
    async json() {
      throw new SyntaxError("invalid json");
    },
  }));
  await env.run("autoFillMetadata");
  assert.equal(env.swalCalls.at(-1).title, "Gagal");
  assert.equal(env.swalCalls.at(-1).text, "Respons server tidak valid (500).");
  assert.equal(env.getElement("btn-auto-meta").disabled, false);
}

async function testMusicConnectionError() {
  const env = createEnv("music");
  env.getElement("audio-input").files = [
    new MockFile([new Uint8Array([1])], "lagu.mp3", { type: "audio/mpeg" }),
  ];
  env.setFetch(async () => {
    throw new TypeError("Failed to fetch");
  });
  await env.run("autoFillMetadata");
  assert.equal(env.fetchCalls.length, 1);
  assert.equal(env.swalCalls.at(-1).title, "Kesalahan");
  assert.equal(
    env.swalCalls.at(-1).text,
    "Terjadi kesalahan koneksi saat memproses metadata.",
  );
  assert.equal(env.getElement("btn-auto-meta").disabled, false);
}

async function testVideoServerMetadata() {
  const env = createEnv("video");
  const video = new MockFile([new Uint8Array([7, 8])], "film.mp4", {
    type: "video/mp4",
  });
  env.getElement("video-input").files = [video];
  env.setFetch(async () =>
    jsonResponse(200, {
      status: "success",
      title: "Video Server",
      description: "Deskripsi Server",
      cover: "iVBORw0KGgo=",
      cover_mime: "image/png",
    }),
  );
  await env.run("autoFillMetadata");
  assert.equal(env.fetchCalls.length, 1);
  assert.equal(env.fetchCalls[0][0], "../api/auto-metadata");
  const form = env.fetchCalls[0][1].body;
  assert.equal(form.entries.find((entry) => entry[0] === "video")[1], video);
  assert.equal(
    form.entries.find((entry) => entry[0] === "csrf_token")[1],
    "csrf-test",
  );
  assert.equal(env.getElement("f-title").value, "Video Server");
  assert.equal(env.getElement("f-desc").value, "Deskripsi Server");
  const thumbFile = env.getElement("thumb-input").files[0];
  assert.equal(thumbFile.type, "image/png");
  assert.match(thumbFile.name, /\.png$/);
  assert.match(env.getElement("thumb-preview").src, /^blob:mock\//);
  assert.equal(env.getElement("thumb-label").textContent, "Thumbnail dari metadata");
  assert.equal(env.swalCalls.at(-1).title, "Metadata ditemukan!");
  assert.equal(env.getElement("btn-auto-meta").disabled, false);
}

async function testVideoDefaultCoverMime() {
  const env = createEnv("video");
  env.getElement("video-input").files = [
    new MockFile([new Uint8Array([7, 8])], "film.mkv", {
      type: "video/x-matroska",
    }),
  ];
  env.setFetch(async () =>
    jsonResponse(200, {
      status: "success",
      title: "Video Server",
      description: "Deskripsi Server",
      cover: "AQID",
    }),
  );
  await env.run("autoFillMetadata");
  const thumbFile = env.getElement("thumb-input").files[0];
  assert.equal(thumbFile.type, "image/jpeg");
  assert.match(thumbFile.name, /\.jpg$/);
  assert.deepEqual(Array.from(thumbFile.parts[0]), [1, 2, 3]);
  assert.match(env.getElement("thumb-preview").src, /^blob:mock\//);
}

async function testVideoPreservesManualThumbnail() {
  const env = createEnv("video");
  const manualFile = new MockFile([new Uint8Array([9])], "manual.jpg", {
    type: "image/jpeg",
  });
  env.getElement("thumb-input").files = [manualFile];
  env.sandbox.handleThumbFile(env.getElement("thumb-input"));
  env.getElement("thumb-label").textContent = "Thumbnail Manual";
  env.getElement("f-title").value = "Judul Pengguna";
  env.getElement("video-input").files = [
    new MockFile([new Uint8Array([1])], "film.mp4", { type: "video/mp4" }),
  ];
  env.setFetch(async () =>
    jsonResponse(200, {
      status: "success",
      title: "Video Server",
      description: "Deskripsi Server",
      cover: "iVBORw0KGgo=",
      cover_mime: "image/png",
    }),
  );
  await env.run("autoFillMetadata");
  assert.equal(env.getElement("f-title").value, "Judul Pengguna");
  assert.equal(env.getElement("f-desc").value, "Deskripsi Server");
  assert.equal(env.getElement("thumb-input").files[0], manualFile);
  assert.equal(env.getElement("thumb-preview").src, "manual:manual.jpg");
  assert.equal(env.getElement("thumb-label").textContent, "Thumbnail Manual");
  assert.equal(env.urlCreated.length, 0);
}

async function testVideoServerError() {
  const env = createEnv("video");
  env.getElement("video-input").files = [
    new MockFile([new Uint8Array([1])], "film.mp4", { type: "video/mp4" }),
  ];
  env.setFetch(async () =>
    jsonResponse(413, {
      status: "error",
      message: "File terlalu besar untuk diproses metadata.",
    }),
  );
  await env.run("autoFillMetadata");
  assert.equal(env.swalCalls.at(-1).title, "Gagal");
  assert.equal(
    env.swalCalls.at(-1).text,
    "File terlalu besar untuk diproses metadata.",
  );
  assert.equal(env.getElement("btn-auto-meta").disabled, false);
}

(async () => {
  await testMusicServerMetadata();
  await testMusicPreservesUserValuesAndManualCover();
  await testMusicServerError();
  await testMusicInvalidResponse();
  await testMusicConnectionError();
  await testVideoServerMetadata();
  await testVideoDefaultCoverMime();
  await testVideoPreservesManualThumbnail();
  await testVideoServerError();
  console.log(
    JSON.stringify({
      ok: true,
      scenarios: [
        "music-server-metadata",
        "music-preserve-user-and-manual-cover",
        "music-server-error",
        "music-invalid-response",
        "music-connection-error",
        "video-server-metadata",
        "video-default-cover-mime",
        "video-preserve-manual-thumbnail",
        "video-server-error",
      ],
    }),
  );
})().catch((error) => {
  console.error(error && error.stack ? error.stack : error);
  process.exit(1);
});
