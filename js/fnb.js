/* =========================================================
 * Smart Warnet Portal - Logika Client-Side Food & Drinks (F&B)
 * Vanilla JavaScript Murni (selaras dengan js/booking.js)
 * ========================================================= */

document.addEventListener("DOMContentLoaded", function () {
    var config = window.FNB_CONFIG || {};
    var menus = config.menus || {};
    var activeBookings = config.activeBookings || [];

    var state = {
        category: "all",
        search: "",
        cart: {},
        selectedBookingId: activeBookings.length > 0 ? Number(activeBookings[0].id) : 0
    };

    var searchInput = document.getElementById("fnbSearchInput");
    var emptySearchBox = document.getElementById("fnbEmptySearch");
    var cartItemCountEl = document.getElementById("cartItemCount");
    var cartTotalPriceEl = document.getElementById("cartTotalPrice");
    var cartBookingSelect = document.getElementById("cartBookingSelect");
    var btnOpenOrderModal = document.getElementById("btnOpenOrderModal");

    var orderModal = document.getElementById("fnbOrderModal");
    var btnCloseOrderModal = document.getElementById("btnCloseOrderModal");
    var btnCancelOrderModal = document.getElementById("btnCancelOrderModal");
    var modalBookingSelect = document.getElementById("modalBookingSelect");
    var modalItemList = document.getElementById("modalItemList");
    var modalTotalPrice = document.getElementById("modalTotalPrice");
    var orderCatatan = document.getElementById("orderCatatan");
    var hiddenIdBooking = document.getElementById("hiddenIdBooking");
    var hiddenItemsJson = document.getElementById("hiddenItemsJson");
    var btnSubmitOrder = document.getElementById("btnSubmitOrder");
    var orderForm = document.getElementById("fnbOrderForm");
    var toastEl = document.getElementById("fnbToast");
    var toastTimer = null;

    // Pasang placeholder via JS agar markup XHTML 1.0 tetap valid
    if (searchInput) {
        searchInput.setAttribute("placeholder", "Cari menu makanan / minuman...");
    }
    if (orderCatatan) {
        orderCatatan.setAttribute("placeholder", "Contoh: es sedikit, sambal dipisah, dll.");
        orderCatatan.setAttribute("maxlength", "300");
    }

    function formatRupiah(amount) {
        return "Rp " + Number(amount || 0).toLocaleString("id-ID");
    }

    function escapeHtml(text) {
        return String(text)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    function showToast(message) {
        if (!toastEl) {
            return;
        }
        toastEl.textContent = message;
        toastEl.classList.add("show");
        if (toastTimer) {
            clearTimeout(toastTimer);
        }
        toastTimer = setTimeout(function () {
            toastEl.classList.remove("show");
        }, 2600);
    }

    function getCartStats() {
        var totalItems = 0;
        var totalPrice = 0;
        var keys = Object.keys(state.cart);
        var i;

        for (i = 0; i < keys.length; i++) {
            var menuId = keys[i];
            var qty = Number(state.cart[menuId]) || 0;
            var menu = menus[menuId];
            if (qty > 0 && menu) {
                totalItems += qty;
                totalPrice += Number(menu.price) * qty;
            }
        }

        return {
            totalItems: totalItems,
            totalPrice: totalPrice
        };
    }

    function updateItemControl(menuId) {
        var qty = Number(state.cart[menuId]) || 0;
        var addBtn = document.getElementById("fnb-add-" + menuId);
        var stepper = document.getElementById("fnb-stepper-" + menuId);
        var qtyEl = document.getElementById("fnb-qty-" + menuId);
        var cardEl = document.getElementById("fnb-card-" + menuId);

        if (qty > 0) {
            if (addBtn) addBtn.classList.add("fnb-hidden");
            if (stepper) stepper.classList.remove("fnb-hidden");
            if (qtyEl) qtyEl.textContent = String(qty);
            if (cardEl) cardEl.classList.add("in-cart");
        } else {
            if (addBtn) addBtn.classList.remove("fnb-hidden");
            if (stepper) stepper.classList.add("fnb-hidden");
            if (qtyEl) qtyEl.textContent = "0";
            if (cardEl) cardEl.classList.remove("in-cart");
        }
    }

    function updateCartBar() {
        var stats = getCartStats();
        if (cartItemCountEl) {
            cartItemCountEl.textContent = String(stats.totalItems);
        }
        if (cartTotalPriceEl) {
            cartTotalPriceEl.textContent = formatRupiah(stats.totalPrice);
        }
        if (btnOpenOrderModal) {
            btnOpenOrderModal.disabled = (stats.totalItems <= 0);
        }
    }

    function changeItemQty(menuId, delta) {
        var key = String(menuId || "").trim();
        var menu = menus[key];
        if (!menu) {
            return;
        }

        var current = Number(state.cart[key]) || 0;
        var next = current + delta;
        var maxAllowed = 10;

        if (next > maxAllowed) {
            showToast("Maksimal " + maxAllowed + " porsi per menu.");
            next = maxAllowed;
        }

        if (next <= 0) {
            delete state.cart[key];
        } else {
            state.cart[key] = next;
        }

        updateItemControl(key);
        updateCartBar();
    }

    // Filter kategori & pencarian real-time
    function applyFilter() {
        var query = state.search.toLowerCase().trim();
        var groups = document.querySelectorAll(".fnb-category-group");
        var totalVisible = 0;
        var i;

        for (i = 0; i < groups.length; i++) {
            var group = groups[i];
            var groupId = group.id || "";
            var groupCat = groupId.replace(/^fnb-cat-/, "");
            var catMatches = (state.category === "all" || state.category === groupCat);

            if (!catMatches) {
                group.classList.add("fnb-hidden");
                continue;
            }

            var cards = group.querySelectorAll(".fnb-item-card");
            var visibleInGroup = 0;
            var j;

            for (j = 0; j < cards.length; j++) {
                var card = cards[j];
                var idStr = (card.id || "").replace(/^fnb-card-/, "");
                var menu = menus[idStr];
                var textMatch = true;

                if (query !== "" && menu) {
                    var hay = (menu.name + " " + menu.description).toLowerCase();
                    textMatch = (hay.indexOf(query) !== -1);
                }

                if (textMatch) {
                    card.classList.remove("fnb-hidden");
                    visibleInGroup++;
                    totalVisible++;
                } else {
                    card.classList.add("fnb-hidden");
                }
            }

            if (visibleInGroup > 0) {
                group.classList.remove("fnb-hidden");
            } else {
                group.classList.add("fnb-hidden");
            }
        }

        if (emptySearchBox) {
            if (totalVisible === 0 && Object.keys(menus).length > 0) {
                emptySearchBox.classList.remove("fnb-hidden");
            } else {
                emptySearchBox.classList.add("fnb-hidden");
            }
        }
    }

    // Event chips kategori
    var catButtons = document.querySelectorAll("#fnbCategoryChips .fnb-chip");
    catButtons.forEach(function (btn) {
        btn.addEventListener("click", function () {
            catButtons.forEach(function (b) {
                b.classList.remove("on");
            });
            btn.classList.add("on");
            state.category = btn.value || "all";
            applyFilter();
        });
    });

    // Event pencarian
    if (searchInput) {
        searchInput.addEventListener("input", function () {
            state.search = searchInput.value || "";
            applyFilter();
        });
    }

    // Event tombol + Tambah, - dan +
    var addButtons = document.querySelectorAll(".fnb-btn-add");
    addButtons.forEach(function (btn) {
        btn.addEventListener("click", function () {
            changeItemQty(btn.value, 1);
        });
    });

    var minusButtons = document.querySelectorAll(".fnb-step-minus");
    minusButtons.forEach(function (btn) {
        btn.addEventListener("click", function () {
            changeItemQty(btn.value, -1);
        });
    });

    var plusButtons = document.querySelectorAll(".fnb-step-plus");
    plusButtons.forEach(function (btn) {
        btn.addEventListener("click", function () {
            changeItemQty(btn.value, 1);
        });
    });

    // Sinkronisasi pilihan meja PC antara cart bar & modal
    function syncSelectedBooking(bookingId) {
        state.selectedBookingId = Number(bookingId) || 0;
        if (cartBookingSelect) {
            cartBookingSelect.value = String(state.selectedBookingId);
        }
        if (modalBookingSelect) {
            modalBookingSelect.value = String(state.selectedBookingId);
        }
        if (hiddenIdBooking) {
            hiddenIdBooking.value = String(state.selectedBookingId);
        }
    }

    if (cartBookingSelect) {
        cartBookingSelect.addEventListener("change", function () {
            syncSelectedBooking(cartBookingSelect.value);
        });
    }

    if (modalBookingSelect) {
        modalBookingSelect.addEventListener("change", function () {
            syncSelectedBooking(modalBookingSelect.value);
        });
    }

    // Buka & tutup modal konfirmasi pesanan
    function openOrderModal() {
        var stats = getCartStats();
        if (stats.totalItems <= 0) {
            showToast("Pilih minimal 1 menu terlebih dahulu.");
            return;
        }

        if (modalItemList) {
            var html = "";
            var keys = Object.keys(state.cart);
            var i;
            for (i = 0; i < keys.length; i++) {
                var id = keys[i];
                var qty = Number(state.cart[id]) || 0;
                var menu = menus[id];
                if (qty > 0 && menu) {
                    var sub = Number(menu.price) * qty;
                    html += '<div class="fnb-modal-item-row">'
                        + '<span class="fnb-modal-item-name">'
                        + escapeHtml(qty + "x " + menu.name)
                        + '</span>'
                        + '<span class="fnb-modal-item-sub">'
                        + escapeHtml(formatRupiah(sub))
                        + '</span>'
                        + '</div>';
                }
            }
            modalItemList.innerHTML = html;
        }

        if (modalTotalPrice) {
            modalTotalPrice.textContent = formatRupiah(stats.totalPrice);
        }

        if (hiddenItemsJson) {
            hiddenItemsJson.value = JSON.stringify(state.cart);
        }

        syncSelectedBooking(state.selectedBookingId);

        if (btnSubmitOrder) {
            btnSubmitOrder.disabled = (activeBookings.length === 0 || state.selectedBookingId <= 0);
        }

        if (orderModal) {
            orderModal.classList.remove("fnb-hidden");
        }
    }

    function closeOrderModal() {
        if (orderModal) {
            orderModal.classList.add("fnb-hidden");
        }
    }

    if (btnOpenOrderModal) {
        btnOpenOrderModal.addEventListener("click", openOrderModal);
    }
    if (btnCloseOrderModal) {
        btnCloseOrderModal.addEventListener("click", closeOrderModal);
    }
    if (btnCancelOrderModal) {
        btnCancelOrderModal.addEventListener("click", closeOrderModal);
    }
    if (orderModal) {
        orderModal.addEventListener("click", function (ev) {
            if (ev.target === orderModal) {
                closeOrderModal();
            }
        });
    }

    document.addEventListener("keydown", function (ev) {
        if (ev.key === "Escape" && orderModal && !orderModal.classList.contains("fnb-hidden")) {
            closeOrderModal();
        }
    });

    if (orderForm) {
        orderForm.addEventListener("submit", function (ev) {
            var stats = getCartStats();
            if (stats.totalItems <= 0) {
                showToast("Keranjang pesanan masih kosong.");
                ev.preventDefault();
                return false;
            }
            if (state.selectedBookingId <= 0) {
                showToast("Anda harus memiliki booking PC aktif untuk memesan F&B.");
                ev.preventDefault();
                return false;
            }
            if (hiddenIdBooking) {
                hiddenIdBooking.value = String(state.selectedBookingId);
            }
            if (hiddenItemsJson) {
                hiddenItemsJson.value = JSON.stringify(state.cart);
            }
        });
    }

    // Konfirmasi pembatalan pesanan di riwayat
    var cancelForms = document.querySelectorAll(".fnb-cancel-form");
    cancelForms.forEach(function (frm) {
        frm.addEventListener("submit", function (ev) {
            if (!window.confirm("Batalkan pesanan F&B ini?")) {
                ev.preventDefault();
            }
        });
    });

    updateCartBar();
});
