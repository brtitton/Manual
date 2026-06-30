document.addEventListener("DOMContentLoaded", () => {
    // Helper de feedback — delega ao toast global (premissa: zero alert/confirm nativo)
    function _pAlert(msg, type = 'error') {
        if (window.showToast) window.showToast(msg, type);
        else console[type === 'error' ? 'error' : 'log']('[profile]', msg);
    }

    /* =========================
       SUBMENU SIDEBAR
    ========================== */
    document.querySelectorAll(".submenu-toggle").forEach((btn) => {
        btn.addEventListener("click", (e) => {
            e.preventDefault();
            btn.parentElement.classList.toggle("open");
        });
    });

    /* =========================
       BOTÃO FIXAR / EXPANDIR SIDEBAR
    ========================== */
    const toggleBtn = document.getElementById("sidebar-toggle");
    const toggleIcon = document.getElementById("sidebar-toggle-icon");
    const sidebar = document.querySelector(".sidebar");

    function updateBtnPosition() {
        if (!toggleBtn || !sidebar) return;

        if (sidebar.classList.contains("fixa") || sidebar.matches(":hover")) {
            toggleBtn.classList.add("expanded");
        } else {
            toggleBtn.classList.remove("expanded");
        }
    }

    if (toggleBtn && toggleIcon && sidebar) {
        toggleBtn.addEventListener("click", () => {
            sidebar.classList.toggle("fixa");
            toggleIcon.textContent = sidebar.classList.contains("fixa")
                ? "close"
                : "chevron_right";

            updateBtnPosition();
        });

        sidebar.addEventListener("mouseenter", updateBtnPosition);
        sidebar.addEventListener("mouseleave", updateBtnPosition);

        updateBtnPosition();
    }

    /* =========================
       CROP + UPLOAD FOTO PERFIL
    ========================== */
    const inputFoto = document.getElementById("uploadFoto");
    const avatar = document.getElementById("profileAvatar");
    const navbarAvatar = document.querySelector(".user-profile img");

    const cropModal = document.getElementById("cropModal");
    const cropImage = document.getElementById("cropImage");
    const btnCancelCrop = document.getElementById("cancelCrop");
    const btnSaveCrop = document.getElementById("saveCrop");

    let cropper = null;
    let currentObjectUrl = null;
    let isUploading = false;

    function openCropModal() {
        cropModal?.classList.add("active");
        document.body.classList.add("modal-open");
    }

    function closeCropModal() {
        cropModal?.classList.remove("active");
        document.body.classList.remove("modal-open");
    }

    function destroyOnlyCropper() {
        if (cropper) {
            cropper.destroy();
            cropper = null;
        }
    }

    function cleanupObjectUrl() {
        if (currentObjectUrl) {
            URL.revokeObjectURL(currentObjectUrl);
            currentObjectUrl = null;
        }
    }

    function resetCropState() {
        destroyOnlyCropper();
        cleanupObjectUrl();

        if (cropImage) {
            cropImage.removeAttribute("src");
            cropImage.onload = null;
        }

        if (inputFoto) {
            inputFoto.value = "";
        }
    }

    if (inputFoto && cropImage && btnCancelCrop && btnSaveCrop) {
        inputFoto.addEventListener("change", () => {
            const file = inputFoto.files?.[0];
            if (!file) return;

            if (!file.type.startsWith("image/")) {
                _pAlert("Selecione um arquivo de imagem válido.");
                inputFoto.value = "";
                return;
            }

            destroyOnlyCropper();
            cleanupObjectUrl();

            currentObjectUrl = URL.createObjectURL(file);

            cropImage.onload = () => {
                destroyOnlyCropper();

                cropper = new Cropper(cropImage, {
                    aspectRatio: 1,
                    viewMode: 1,
                    dragMode: "move",
                    autoCropArea: 0.8,
                    responsive: true,
                    background: false,
                    movable: true,
                    zoomable: true,
                    rotatable: false,
                    scalable: false,
                    cropBoxResizable: true,
                    cropBoxMovable: true,
                    guides: true,
                    center: true,
                    highlight: false,
                    toggleDragModeOnDblclick: false
                });
            };

            openCropModal();
            cropImage.src = currentObjectUrl;
        });

        btnCancelCrop.addEventListener("click", () => {
            if (isUploading) return;

            closeCropModal();
            resetCropState();
        });

        btnSaveCrop.addEventListener("click", () => {
            if (!cropper || isUploading) return;

            isUploading = true;
            btnSaveCrop.disabled = true;
            btnSaveCrop.textContent = "Salvando...";

            const canvas = cropper.getCroppedCanvas({
                width: 400,
                height: 400,
                imageSmoothingEnabled: true,
                imageSmoothingQuality: "high"
            });

            if (!canvas) {
                _pAlert("Não foi possível preparar a imagem.");
                isUploading = false;
                btnSaveCrop.disabled = false;
                btnSaveCrop.textContent = "Salvar";
                return;
            }

            canvas.toBlob(async (blob) => {
                if (!blob) {
                    _pAlert("Não foi possível gerar a imagem recortada.");
                    isUploading = false;
                    btnSaveCrop.disabled = false;
                    btnSaveCrop.textContent = "Salvar";
                    return;
                }

                const formData = new FormData();
                formData.append("foto", blob, "avatar.png");
                formData.append("csrf_token", window.CSRF_TOKEN || "");

                try {
                    const response = await fetch("includes/api/usuarios/upload_profile_photo.php", {
                        method: "POST",
                        body: formData,
                        credentials: "same-origin"
                    });

                    const data = await response.json();

                    if (!data.success) {
                        _pAlert(data.message || "Não foi possível atualizar a foto.");
                        return;
                    }

                    const newSrc = data.foto + "?v=" + Date.now();

                    if (avatar) avatar.src = newSrc;
                    if (navbarAvatar) navbarAvatar.src = newSrc;

                    closeCropModal();
                    resetCropState();
                } catch (error) {
                    console.error("Erro ao enviar foto:", error);
                    _pAlert("Erro ao enviar foto.");
                } finally {
                    isUploading = false;
                    btnSaveCrop.disabled = false;
                    btnSaveCrop.textContent = "Salvar";
                }
            }, "image/png", 0.95);
        });

        cropModal?.addEventListener("click", (e) => {
            if (e.target === cropModal && !isUploading) {
                closeCropModal();
                resetCropState();
            }
        });

        document.addEventListener("keydown", (e) => {
            if (e.key === "Escape" && cropModal?.classList.contains("active") && !isUploading) {
                closeCropModal();
                resetCropState();
            }
        });
    }
});
