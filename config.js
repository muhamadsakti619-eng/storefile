/* ============================================================
   GSS TEAM STORE - KONFIGURASI PUSAT (EDIT 1 FILE INI SAJA)
   Ubah versi, notifikasi atas, dan nomor WA/DANA admin di sini,
   otomatis berubah & auto-refresh di seluruh halaman website.
   ============================================================ */

window.GSS_CONFIG = {
    // 0. Ubah versi ini setiap kali Anda mengupdate website agar browser pengunjung otomatis refresh:
    version: "2026.12.11-1",

    // 1. Notifikasi atas yang tampil di SEMUA halaman:
    notifikasiAtas: "🔥 WELCOME TO UPDATE FREE FIRE OBB55 2026",

    // 2. Nomor WhatsApp Admin & No. DANA Tujuan (format 628xxx tanpa +):
    noWaAdmin: "6285151629006",

    // 3. Watermark Bukti Transfer:
    watermarkLogo: "logo.jpg",
    watermarkOpacity: 0.5, // 50%

    // 4B. Penyimpanan Foto Permanen Cloud (Opsional - Cloudinary Gratis 25GB):
    // Isi cloudName & uploadPreset (Unsigned) agar foto bukti TF tersimpan permanen di cloud walau pindah Hostinger.
    cloudinaryCloudName: "",
    cloudinaryUploadPreset: "",

    // 5. Payload QRIS Statis Xinn Store:
    staticQris: "00020101021126570011ID.DANA.WWW011893600915380519083602098051908360303UMI51440014ID.CO.QRIS.WWW0215ID10243644800600303UMI5204549953033605802ID5910Xinn Store6013Kota Surabaya6105602726304EBE0",

    // 6. Interval cek pembaruan otomatis (ms) - 20000 = 20 detik:
    autoRefreshCheckMs: 20000,

    // 7. Footer & Nama Store:
    footerText: "© 2026 GSS TEAM STORE • Xinn Store QRIS Official"
};

window.GSS_WA_LINK = function (pesan) {
    const wa = (window.GSS_CONFIG.noWaAdmin || "").replace(/[^0-9]/g, "");
    const text = encodeURIComponent(pesan || "Halo Admin GSS TEAM, saya mau tanya produk.");
    return `https://wa.me/${wa}?text=${text}`;
};

// Format nomor DANA lokal (08xxx) otomatis mengikuti noWaAdmin
window.GSS_DANA_NUMBER = function () {
    const digits = (window.GSS_CONFIG.noWaAdmin || "").replace(/[^0-9]/g, "");
    if (digits.startsWith("62")) return "0" + digits.slice(2);
    if (digits.startsWith("8")) return "0" + digits;
    return digits;
};

(function initGlobalUI() {
    function applyConfig() {
        const cfg = window.GSS_CONFIG;

        // 1. Render / Update Notifikasi Atas di semua halaman
        let banner = document.getElementById("global-top-banner");
        if (!banner && document.body) {
            banner = document.createElement("div");
            banner.id = "global-top-banner";
            banner.className = "top-banner" + (document.querySelector(".container.wide") ? " wide" : "");
            document.body.insertBefore(banner, document.body.firstChild);
        }
        if (banner) {
            banner.textContent = cfg.notifikasiAtas;
        }

        // 2. Update semua link WA Admin otomatis
        document.querySelectorAll("[data-wa-admin]").forEach(el => {
            const msg = el.getAttribute("data-wa-msg") || "Halo Admin GSS TEAM, saya mau tanya produk.";
            el.href = window.GSS_WA_LINK(msg);
        });

        // 3. Update semua elemen nomor DANA otomatis
        document.querySelectorAll("[data-dana-number]").forEach(el => {
            el.textContent = window.GSS_DANA_NUMBER();
        });

        // 4. Update semua footer otomatis
        document.querySelectorAll("[data-gss-footer]").forEach(el => {
            el.textContent = cfg.footerText;
        });
    }

    function initParticles() {
        let canvas = document.getElementById("bg-canvas");
        if (!canvas && document.body) {
            canvas = document.createElement("canvas");
            canvas.id = "bg-canvas";
            document.body.insertBefore(canvas, document.body.firstChild);
        }
        if (!canvas || canvas.dataset.init === "1") return;
        canvas.dataset.init = "1";

        const ctx = canvas.getContext("2d");
        let particles = [];
        function resizeCanvas() {
            canvas.width = window.innerWidth;
            canvas.height = window.innerHeight;
        }
        window.addEventListener("resize", resizeCanvas);
        resizeCanvas();

        class Particle {
            constructor() {
                this.x = Math.random() * canvas.width;
                this.y = Math.random() * canvas.height;
                this.size = Math.random() * 2 + 1;
                this.speedX = (Math.random() - 0.5) * 0.4;
                this.speedY = (Math.random() - 0.5) * 0.4;
            }
            update() {
                this.x += this.speedX;
                this.y += this.speedY;
                if (this.x < 0 || this.x > canvas.width) this.speedX *= -1;
                if (this.y < 0 || this.y > canvas.height) this.speedY *= -1;
            }
            draw() {
                ctx.fillStyle = "rgba(52, 211, 153, 0.28)";
                ctx.beginPath();
                ctx.arc(this.x, this.y, this.size, 0, Math.PI * 2);
                ctx.fill();
            }
        }

        for (let i = 0; i < 40; i++) particles.push(new Particle());
        function animate() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            particles.forEach(p => { p.update(); p.draw(); });
            requestAnimationFrame(animate);
        }
        animate();
    }

    // Auto-Refresh saat website / config.js / style.css / HTML diperbarui di server
    function initAutoRefresh() {
        if (!window.location.protocol.startsWith("http")) return;
        const intervalMs = (window.GSS_CONFIG && window.GSS_CONFIG.autoRefreshCheckMs) || 20000;
        const loadedCfgVersion = (window.GSS_CONFIG && window.GSS_CONFIG.version) || "";
        let baselineSignature = null;
        let pendingReload = false;
        let reloadScheduled = false;

        function getLoadedAssetVersion(fileName) {
            const el = document.querySelector(`link[href*="${fileName}"], script[src*="${fileName}"]`);
            if (!el) return "";
            const raw = el.getAttribute("href") || el.getAttribute("src") || "";
            const match = raw.match(/[?&]v=([^&#]+)/);
            return match ? match[1] : "";
        }

        const loadedCssV = getLoadedAssetVersion("style.css");
        const loadedCfgV = getLoadedAssetVersion("config.js");

        function canAutoReloadNow() {
            try {
                const last = Number(sessionStorage.getItem("gss_last_auto_reload") || "0");
                return (Date.now() - last) > 30000;
            } catch (e) {
                return true;
            }
        }

        function markAutoReloadNow() {
            try {
                sessionStorage.setItem("gss_last_auto_reload", String(Date.now()));
            } catch (e) {}
        }

        function isUserBusyInForm() {
            const active = document.activeElement;
            if (active && ["INPUT", "TEXTAREA", "SELECT"].includes((active.tagName || "").toUpperCase())) {
                return true;
            }
            const fileEl = document.getElementById("buktiFile");
            if (fileEl && fileEl.files && fileEl.files.length > 0) {
                return true;
            }
            return false;
        }

        function triggerReloadNotice() {
            if (reloadScheduled) return;
            if (isUserBusyInForm()) {
                pendingReload = true;
                return;
            }
            if (!canAutoReloadNow()) return;
            reloadScheduled = true;
            markAutoReloadNow();

            const banner = document.getElementById("global-top-banner");
            if (banner) {
                banner.textContent = "🔄 Pembaruan website terdeteksi! Memuat versi terbaru...";
            }
            const cssLink = document.querySelector('link[href*="style.css"]');
            if (cssLink) {
                cssLink.href = "style.css?v=" + Date.now();
            }
            setTimeout(() => {
                const url = new URL(window.location.href);
                url.searchParams.set("_v", String(Date.now()));
                window.location.replace(url.toString());
            }, 900);
        }

        function hashQuick(s) {
            let h = 0;
            for (let i = 0; i < s.length; i++) {
                h = ((h << 5) - h + s.charCodeAt(i)) | 0;
            }
            return h;
        }

        function extractMainHtml(htmlTxt) {
            if (!htmlTxt) return "";
            const mainMatch = htmlTxt.match(/<main[\s\S]*?<\/main>/i);
            const titleMatch = htmlTxt.match(/<title[\s\S]*?<\/title>/i);
            return (titleMatch ? titleMatch[0] : "") + "|" + (mainMatch ? mainMatch[0] : "");
        }

        function extractAttrVersion(htmlTxt, fileName) {
            if (!htmlTxt) return "";
            const re = new RegExp(fileName.replace(".", "\\.") + "\\?v=([^\"'\\s&>]+)");
            const m = htmlTxt.match(re);
            return m ? m[1] : "";
        }

        function extractConfigVersion(cfgTxt) {
            if (!cfgTxt) return "";
            const m = cfgTxt.match(/version\s*:\s*["']([^"']+)["']/);
            return m ? m[1] : "";
        }

        function getPageCheckUrl() {
            const url = new URL(window.location.href);
            url.searchParams.delete("_v");
            url.searchParams.set("nocache", String(Date.now()));
            return url.toString();
        }

        async function fetchSnapshot() {
            try {
                const ts = Date.now();
                const [cfgRes, cssRes, pageRes] = await Promise.all([
                    fetch("config.js?nocache=" + ts, { cache: "no-store" }),
                    fetch("style.css?nocache=" + ts, { cache: "no-store" }),
                    fetch(getPageCheckUrl(), { cache: "no-store" })
                ]);
                const cfgTxt = cfgRes.ok ? await cfgRes.text() : "";
                const cssTxt = cssRes.ok ? await cssRes.text() : "";
                const pageTxt = pageRes.ok ? await pageRes.text() : "";
                if (!cfgTxt && !cssTxt && !pageTxt) return null;

                const pageCore = extractMainHtml(pageTxt);
                const sig =
                    cfgTxt.length + ":" + hashQuick(cfgTxt) + "|" +
                    cssTxt.length + ":" + hashQuick(cssTxt) + "|" +
                    pageCore.length + ":" + hashQuick(pageCore);

                return {
                    signature: sig,
                    serverCfgVersion: extractConfigVersion(cfgTxt),
                    serverCssV: extractAttrVersion(pageTxt, "style.css"),
                    serverCfgV: extractAttrVersion(pageTxt, "config.js")
                };
            } catch (e) {
                return null;
            }
        }

        function hasStaleLoadedVersion(snap) {
            if (!snap) return false;
            if (snap.serverCfgVersion && loadedCfgVersion && snap.serverCfgVersion !== loadedCfgVersion) {
                return true;
            }
            if (snap.serverCssV && loadedCssV && snap.serverCssV !== loadedCssV) {
                return true;
            }
            if (snap.serverCfgV && loadedCfgV && snap.serverCfgV !== loadedCfgV) {
                return true;
            }
            return false;
        }

        // Ambil snapshot awal saat halaman dibuka & langsung cek apakah halaman yang dibuka berasal dari cache lama
        fetchSnapshot().then(snap => {
            if (!snap) return;
            baselineSignature = snap.signature;
            if (hasStaleLoadedVersion(snap)) {
                triggerReloadNotice();
            }
        });

        async function checkForUpdates() {
            if (document.hidden || reloadScheduled) return;
            if (pendingReload && !isUserBusyInForm()) {
                triggerReloadNotice();
                return;
            }
            const latest = await fetchSnapshot();
            if (!latest) return;
            if (hasStaleLoadedVersion(latest) || (baselineSignature && latest.signature !== baselineSignature)) {
                triggerReloadNotice();
            }
        }

        setInterval(checkForUpdates, intervalMs);

        // Juga cek langsung saat tab kembali aktif
        document.addEventListener("visibilitychange", checkForUpdates);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            applyConfig();
            initParticles();
            initAutoRefresh();
        });
    } else {
        applyConfig();
        initParticles();
        initAutoRefresh();
    }
})();
