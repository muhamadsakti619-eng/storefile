/* ============================================================
   GSS TEAM STORE - PROTEKSI KEAMANAN & ANTI INSPEKSI
   ============================================================ */
(function () {
    "use strict";

    // 1. Blokir Klik Kanan
    document.addEventListener("contextmenu", function (e) {
        e.preventDefault();
        return false;
    });

    // 2. Blokir Shortcut DevTools, View Source, Save & Print
    document.addEventListener("keydown", function (e) {
        const key = (e.key || "").toUpperCase();
        const isF12 = e.key === "F12" || e.keyCode === 123;
        const isWinDevTools = e.ctrlKey && e.shiftKey && ["I", "J", "C", "K"].includes(key);
        const isMacDevTools = e.metaKey && e.altKey && ["I", "J", "C", "U"].includes(key);
        const isSourceSavePrint = (e.ctrlKey || e.metaKey) && ["U", "S", "P"].includes(key);

        if (isF12 || isWinDevTools || isMacDevTools || isSourceSavePrint) {
            e.preventDefault();
            e.stopPropagation();
            return false;
        }
    }, true);

    // 3. Blokir Drag & Drop Gambar / Elemen
    document.addEventListener("dragstart", function (e) {
        e.preventDefault();
        return false;
    });

    // 4. Blokir Copy / Cut / Select di luar input form
    function isEditableTarget(target) {
        if (!target || !target.tagName) return false;
        const tag = target.tagName.toUpperCase();
        return tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT";
    }

    document.addEventListener("selectstart", function (e) {
        if (!isEditableTarget(e.target)) {
            e.preventDefault();
            return false;
        }
    });

    document.addEventListener("copy", function (e) {
        if (!isEditableTarget(e.target)) {
            e.preventDefault();
            return false;
        }
    });

    document.addEventListener("cut", function (e) {
        if (!isEditableTarget(e.target)) {
            e.preventDefault();
            return false;
        }
    });

    // 5. Anti-Clickjacking / Frame-Busting
    if (window.self !== window.top) {
        try {
            window.top.location.href = window.self.location.href;
        } catch (err) {
            document.documentElement.innerHTML = "";
        }
    }
})();
