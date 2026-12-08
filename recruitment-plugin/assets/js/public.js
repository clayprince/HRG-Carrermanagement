// public.js - Frontend JavaScript for the Recruitment Plugin public area.
(function recruitmentPublicScripts() {
  if (window.RecruitmentPublicScripts) {
    return;
  }
  window.RecruitmentPublicScripts = true;
  document.documentElement.classList.add("js");
  setupPortalRole();
  setupApplicationWizard();
  setupApplicationHistoryControls();
  setupConsentButton();
  setupScreenExplorer();
  setupApplicantAccountMenu();
  setupAccountConfirmationRedirect();
  setupApplicantProfileRepeater();
  setupApplicantProfilePhotoUpload();
  setupPsychotestInfo();
  setupPsychologicalTestProcessing();
  setupPsychotestDeviceCheck();
  setupPsychotestProctoring();
  setupPsychometricAssessments();

  document.addEventListener("click", function handleRecruitmentClick(event) {
    const removeButton = event.target.closest("[data-remove-section]");
    if (removeButton) {
      const section = removeButton.closest("[data-repeatable]");
      if (section) {
        section.remove();
        renumberSections(removeButton.dataset.removeSection);
      }
      return;
    }

    const addButton = event.target.closest("[data-add]");
    if (!addButton) {
      return;
    }

    const type = addButton.dataset.add;
    const repeatable = document.querySelector(`[data-repeatable="${type}"]`);
    if (!repeatable) {
      return;
    }

    const clone = repeatable.cloneNode(true);
    const count =
      document.querySelectorAll(`[data-repeatable="${type}"]`).length + 1;
    const removeControl = document.createElement("button");
    removeControl.type = "button";
    removeControl.className = "daw-recruitment__remove-row";
    removeControl.dataset.removeSection = type;
    removeControl.textContent = "Hapus";
    clone.querySelector(".daw-recruitment__repeatable-title").textContent =
      `${type === "education" ? "PENDIDIKAN" : "PEKERJAAN"} ${count}`;
    clone
      .querySelector(".daw-recruitment__repeatable-title")
      .appendChild(removeControl);
    clone
      .querySelectorAll("input, select, textarea")
      .forEach(function clearField(field) {
        field.value = "";
        if (
          field.type === "file" ||
          field.type === "checkbox" ||
          field.type === "radio"
        ) {
          field.checked = false;
        }
      });
    repeatable.parentNode.insertBefore(clone, addButton);
  });

  function renumberSections(type) {
    document
      .querySelectorAll(`[data-repeatable="${type}"]`)
      .forEach(function updateSectionTitle(section, index) {
        const title = section.querySelector(
          ".daw-recruitment__repeatable-title",
        );
        const label = type === "education" ? "PENDIDIKAN" : "PEKERJAAN";
        const removeControl = title.querySelector("[data-remove-section]");
        title.textContent = `${label} ${index + 1}`;
        if (removeControl) {
          title.appendChild(removeControl);
        }
      });
  }

  function setupPortalRole() {
    const roleSelect = document.querySelector("[data-portal-role]");
    const forgotLink = document.querySelector("[data-portal-forgot]");
    const forgotModal = document.querySelector("[data-portal-forgot-modal]");
    if (!roleSelect || !forgotLink || !forgotModal) {
      return;
    }

    const updateForgotLink = function updateForgotLink() {
      const isDepartment = "user_department" === roleSelect.value;
      forgotLink.href =
        isDepartment
          ? roleSelect.dataset.forgotDepartment
          : roleSelect.dataset.forgotHr;
      forgotModal.querySelector("[data-portal-forgot-department]").hidden =
        !isDepartment;
      forgotModal.querySelector("[data-portal-forgot-hr]").hidden =
        isDepartment;
    };

    const openForgotModal = function openForgotModal(event) {
      event.preventDefault();
      updateForgotLink();
      forgotModal.showModal();
    };

    roleSelect.addEventListener("change", updateForgotLink);
    forgotLink.addEventListener("click", openForgotModal);
    forgotModal
      .querySelector("[data-portal-forgot-close]")
      .addEventListener("click", function closeForgotModal() {
        forgotModal.close();
      });
    updateForgotLink();

    if ("true" === forgotModal.dataset.autoOpen) {
      forgotModal.showModal();
    }
  }

  function setupPsychotestInfo() {
    const dialog = document.querySelector("[data-psychotest-info-dialog]");
    if (!dialog || typeof dialog.showModal !== "function") {
      return;
    }

    document.addEventListener("click", function handlePsychotestInfoClick(event) {
      const openButton = event.target.closest("[data-open-psychotest-info]");
      if (openButton) {
        dialog.showModal();
        return;
      }

      const closeButton = event.target.closest("[data-close-psychotest-info]");
      if (closeButton) {
        dialog.close();
      }
    });

    dialog.addEventListener("click", function closePsychotestInfoOnBackdrop(event) {
      if (event.target === dialog) {
        dialog.close();
      }
    });

    if ("true" === dialog.dataset.autoOpen) {
      dialog.showModal();
    }
  }

  function setupApplicationWizard() {
    const form = document.querySelector("[data-application-wizard]");
    if (!form) {
      return;
    }

    const cards = [...form.querySelectorAll(".daw-recruitment__form-card")];
    const actions = form.querySelector(".daw-recruitment__form-actions");
    if (cards.length < 2 || !actions) {
      return;
    }

    const stepLabels = cards.map(function getStepLabel(card, index) {
      const heading = card.querySelector("h2");
      return heading ? heading.textContent.trim() : `Tahap ${index + 1}`;
    });
    const progress = document.createElement("ol");
    progress.className = "daw-application-wizard__progress";
    progress.setAttribute("aria-label", "Tahapan formulir lamaran");
    const panels = stepLabels.map(function createStep(label, index) {
      const step = index + 1;
      const item = document.createElement("li");
      item.dataset.applicationStepIndicator = String(step);
      const number = document.createElement("span");
      number.textContent = String(step);
      const title = document.createElement("strong");
      title.textContent = label;
      item.append(number, title);
      progress.appendChild(item);

      const panel = document.createElement("div");
      panel.className = "daw-application-wizard__panel";
      panel.dataset.applicationStepPanel = String(step);
      panel.hidden = step !== 1;
      return panel;
    });

    const navigation = document.createElement("div");
    navigation.className = "daw-application-wizard__navigation";
    const back = document.createElement("button");
    back.type = "button";
    back.className = "daw-recruitment__button daw-recruitment__button--muted";
    back.textContent = "Kembali";
    back.hidden = true;
    const next = document.createElement("button");
    next.type = "button";
    next.className = "daw-recruitment__button";
    next.textContent = "Lanjut";
    navigation.append(back, next);

    form.insertBefore(progress, cards[0]);
    cards.forEach(function placeCard(card, index) {
      panels[index].appendChild(card);
    });
    panels.forEach((panel) => form.insertBefore(panel, actions));
    panels[panels.length - 1].appendChild(actions);
    form.insertBefore(navigation, panels[0]);

    let activeStep = 1;
    const renderStep = function renderStep(step) {
      activeStep = step;
      panels.forEach((panel, index) => {
        panel.hidden = index + 1 !== activeStep;
      });
      progress.querySelectorAll("[data-application-step-indicator]").forEach((item) => {
        const itemStep = Number(item.dataset.applicationStepIndicator);
        item.classList.toggle("is-active", itemStep === activeStep);
        item.classList.toggle("is-complete", itemStep < activeStep);
      });
      back.hidden = activeStep === 1;
      next.hidden = activeStep === panels.length;
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    };

    next.addEventListener("click", function goToNextStep() {
      const invalidField = panels[activeStep - 1].querySelector(":invalid");
      if (invalidField) {
        invalidField.reportValidity();
        return;
      }
      renderStep(Math.min(activeStep + 1, panels.length));
    });
    back.addEventListener("click", function goToPreviousStep() {
      renderStep(Math.max(activeStep - 1, 1));
    });
    form.addEventListener("submit", function revealInvalidStep(event) {
      const invalidField = form.querySelector(":invalid");
      if (!invalidField) {
        return;
      }
      const panel = invalidField.closest("[data-application-step-panel]");
      if (panel && Number(panel.dataset.applicationStepPanel) !== activeStep) {
        event.preventDefault();
        renderStep(Number(panel.dataset.applicationStepPanel));
        invalidField.reportValidity();
      }
    });
    renderStep(activeStep);
  }

  function setupApplicationHistoryControls() {
    const filters = document.querySelectorAll("[data-application-filter]");
    const search = document.querySelector("[data-application-search]");
    const rows = [...document.querySelectorAll("[data-application-state]")];
    if (!filters.length || !search || !rows.length) {
      return;
    }

    let activeFilter = "all";
    const updateRows = function updateRows() {
      const query = search.value.trim().toLowerCase();
      rows.forEach((row) => {
        const matchesFilter = "all" === activeFilter
          || activeFilter === row.dataset.applicationState
          || ("finished" === activeFilter && ["accepted", "rejected"].includes(row.dataset.applicationState));
        const matchesSearch = (row.dataset.applicationSearch || "").includes(query);
        row.hidden = !matchesFilter || !matchesSearch;
      });
    };

    filters.forEach((button) => {
      button.addEventListener("click", function setApplicationFilter() {
        activeFilter = button.dataset.applicationFilter;
        filters.forEach((filter) => {
          const isActive = filter === button;
          filter.classList.toggle("is-active", isActive);
          filter.setAttribute("aria-pressed", String(isActive));
        });
        updateRows();
      });
    });
    search.addEventListener("input", updateRows);
  }

  function setupConsentButton() {
    const submitButton = document.querySelector("[data-submit-application]");
    const applicationForm = submitButton ? submitButton.closest("form") : null;
    const consentCheckboxes = document.querySelectorAll("[data-pdp-consent]");
    if (!submitButton || !applicationForm || !consentCheckboxes.length) {
      return;
    }

    const updateSubmitState = function updateSubmitState() {
      const allConsented = [...consentCheckboxes].every(
        (checkbox) => checkbox.checked,
      );
      const previewOnly = "true" === applicationForm.dataset.previewOnly;
      submitButton.disabled = previewOnly || !allConsented;
      submitButton.setAttribute("aria-disabled", String(previewOnly || !allConsented));
    };

    consentCheckboxes.forEach((checkbox) =>
      checkbox.addEventListener("change", updateSubmitState),
    );
    applicationForm.addEventListener("submit", function lockSubmitButton() {
      if (submitButton.disabled) {
        return;
      }
      submitButton.disabled = true;
      submitButton.textContent = "Submitting...";
    });
    updateSubmitState();
  }

  function setupScreenExplorer() {
    const explorer = document.querySelector("[data-screen-explorer]");
    if (!explorer) {
      return;
    }

    const toggle = explorer.querySelector("[data-screen-explorer-toggle]");
    const close = explorer.querySelector("[data-screen-explorer-close]");
    const panel = explorer.querySelector(".daw-screen-explorer__panel");
    const setOpen = function setOpen(isOpen) {
      panel.hidden = !isOpen;
      toggle.setAttribute("aria-expanded", String(isOpen));
      explorer.classList.toggle("is-open", isOpen);
    };

    toggle.addEventListener("click", function toggleExplorer() {
      setOpen(panel.hidden);
    });
    close.addEventListener("click", function closeExplorer() {
      setOpen(false);
    });
    document.addEventListener(
      "keydown",
      function closeExplorerWithEscape(event) {
        if ("Escape" === event.key) {
          setOpen(false);
        }
      },
    );

    const groupButtons = explorer.querySelectorAll(
      "[data-screen-explorer-group-toggle]",
    );
    groupButtons.forEach(function groupButton(groupButtonElement) {
      const parentGroup = groupButtonElement.closest(
        ".daw-screen-explorer__group",
      );
      const body = parentGroup
        ? parentGroup.querySelector(".daw-screen-explorer__group-body")
        : null;
      if (!parentGroup || !body) {
        return;
      }
      groupButtonElement.addEventListener("click", function toggleGroup() {
        const isOpen = parentGroup.classList.contains("is-open");
        parentGroup.classList.toggle("is-open", !isOpen);
        parentGroup.classList.toggle("is-collapsed", isOpen);
        groupButtonElement.setAttribute("aria-expanded", String(!isOpen));
        body.hidden = isOpen;
      });
    });
  }

  function setupAccountConfirmationRedirect() {
    const notice = document.querySelector("[data-account-confirmation-redirect]");
    if (!notice) {
      return;
    }

    window.setTimeout(function redirectToApplicantProfile() {
      window.location.assign(notice.dataset.accountConfirmationRedirect);
    }, 1400);
  }

  function setupApplicantProfileRepeater() {
    document.querySelectorAll("[data-profile-collection]").forEach(syncProfileRowRequirements);
    document.addEventListener("input", function validateProfileRow(event) {
      const section = event.target.closest("[data-profile-collection]");
      if (section) {
        syncProfileRowRequirements(section);
      }
    });
    document.addEventListener("change", function validateProfileRow(event) {
      const section = event.target.closest("[data-profile-collection]");
      if (section) {
        syncProfileRowRequirements(section);
      }
    });

    document.addEventListener("click", function handleProfileRepeaterClick(event) {
      const addTableRowButton = event.target.closest("[data-add-application-table-row]");
      if (addTableRowButton) {
        const tableId = addTableRowButton.dataset.addApplicationTableRow;
        const tableBody = document.querySelector(`[data-application-table-body="${tableId}"]`);
        const nextRow = tableBody?.querySelector("[data-application-table-row][hidden]");
        if (!nextRow) {
          addTableRowButton.disabled = true;
          return;
        }

        nextRow.hidden = false;
        nextRow.querySelectorAll("input, select, textarea").forEach(function enableApplicationTableField(field) {
          field.disabled = false;
        });
        if (!tableBody.querySelector("[data-application-table-row][hidden]")) {
          addTableRowButton.disabled = true;
        }
        return;
      }

      const addButton = event.target.closest("[data-add-profile-row]");
      if (addButton) {
        const collection = addButton.dataset.addProfileRow;
        const section = document.querySelector(`[data-profile-collection="${collection}"]`);
        const template = section?.querySelector(`[data-profile-template="${collection}"]`);
        if (!section || !template) {
          return;
        }

        const rowCount = section.querySelectorAll("[data-profile-row]").length;
        const maximum = Number(addButton.dataset.maxProfileRows || 0);
        if (maximum && rowCount >= maximum) {
          addButton.disabled = true;
          return;
        }

        const indices = [...section.querySelectorAll("[data-profile-row] [name]")]
          .map(function getProfileRowIndex(field) {
            const match = field.name.match(/\[(\d+)\]/);
            return match ? Number(match[1]) : -1;
          })
          .filter((index) => index >= 0);
        const index = indices.length ? Math.max(...indices) + 1 : 0;
        const fragment = template.content.cloneNode(true);
        fragment.querySelectorAll("[name]").forEach(function assignProfileRowIndex(field) {
          field.name = field.name.replace(/__INDEX__/g, String(index));
        });
        const targetContainer = section.querySelector("[data-profile-tbody]") || template.parentElement || section;
        targetContainer.insertBefore(fragment, template);
        updateProfileRowNumbers(section);
        return;
      }

      const removeButton = event.target.closest("[data-remove-profile-row]");
      if (!removeButton) {
        return;
      }
      const row = removeButton.closest("[data-profile-row]");
      const section = removeButton.closest("[data-profile-collection]");
      if (row && section) {
        row.remove();
        updateProfileRowNumbers(section);
      }
    });

    document.querySelectorAll("[data-profile-collection]").forEach(updateProfileRowNumbers);
  }

  function syncProfileRowRequirements(section) {
    section.querySelectorAll("[data-profile-row]").forEach(function validateProfileRow(row) {
      const fields = [...row.querySelectorAll("[name]")];
      const hasValue = fields.some((field) => field.value.trim() !== "");
      fields.forEach(function requireCompletedProfileRow(field) {
        field.required = hasValue;
      });
    });
  }

  function setupApplicantProfilePhotoUpload() {
    const input = document.querySelector("[data-profile-photo-input]");
    const preview = document.querySelector("[data-profile-photo-preview]");
    const status = document.querySelector("[data-profile-photo-status]");
    if (!input || !preview || !status) {
      return;
    }

    const form = input.closest("form");
    const savedPhotoUrl = preview.getAttribute("src") || "";
    const maximumPhotoSize = 5 * 1024 * 1024;
    const maximumDocumentSize = 10 * 1024 * 1024;
    const maximumTotalSize = 25 * 1024 * 1024;
    let previewObjectUrl = "";
    let validationState = savedPhotoUrl ? "saved" : "idle";
    const documentInputs = form
      ? [...form.querySelectorAll("[data-profile-document-input]")]
      : [];
    const uploadSummary = form
      ? form.querySelector("[data-profile-upload-summary]")
      : null;

    function setPhotoStatus(state, message) {
      status.dataset.state = state;
      status.textContent = message;
      updateUploadSummary();
    }

    function setDocumentStatus(field, state, message) {
      const fieldStatus = form
        ? form.querySelector(`[data-profile-document-status="${field}"]`)
        : null;
      if (fieldStatus) {
        fieldStatus.dataset.state = state;
        fieldStatus.textContent = message;
      }
      updateUploadSummary();
    }

    function readableFileSize(size) {
      return size < 1024 * 1024
        ? `${(size / 1024).toFixed(1)} KB`
        : `${(size / (1024 * 1024)).toFixed(2)} MB`;
    }

    function updateUploadSummary() {
      if (!form || !uploadSummary) {
        return true;
      }

      const requiredInputs = [...form.querySelectorAll('input[type="file"][required]')];
      const missingInputs = requiredInputs.filter(
        (fileInput) => !(fileInput.files && fileInput.files.length),
      );
      const allInputs = [input, ...documentInputs];
      const selectedInputs = allInputs.filter(
        (fileInput) => fileInput.files && fileInput.files.length,
      );
      const totalSize = selectedInputs.reduce(
        (sum, fileInput) => sum + fileInput.files[0].size,
        0,
      );
      const rejected = [
        status,
        ...documentInputs
          .map((fileInput) =>
            form.querySelector(
              `[data-profile-document-status="${fileInput.dataset.profileDocumentField}"]`,
            ),
          )
          .filter(Boolean),
      ].some((fieldStatus) => "rejected" === fieldStatus.dataset.state);
      const checking = "checking" === status.dataset.state;
      const pendingFile = selectedInputs.some((fileInput) => {
        if (fileInput === input) {
          return "accepted" !== validationState;
        }
        const fieldStatus = form.querySelector(
          `[data-profile-document-status="${fileInput.dataset.profileDocumentField}"]`,
        );
        return !fieldStatus || "accepted" !== fieldStatus.dataset.state;
      });

      let ready = false;
      if (rejected) {
        uploadSummary.dataset.state = "rejected";
        uploadSummary.textContent =
          "Ada dokumen yang ditolak. Periksa pesan di bawah setiap kolom lalu pilih file yang sesuai.";
      } else if (checking) {
        uploadSummary.dataset.state = "checking";
        uploadSummary.textContent = "Pemeriksaan foto masih berlangsung. Tunggu sebentar.";
      } else if (missingInputs.length) {
        const missingNames = missingInputs.map((fileInput) =>
          "profile_photo" === fileInput.name ? "foto profil" : "CV",
        );
        uploadSummary.dataset.state = "missing";
        uploadSummary.textContent = `Belum lengkap: ${missingNames.join(" dan ")} wajib dipilih sebelum pendaftaran.`;
      } else if (pendingFile) {
        uploadSummary.dataset.state = "checking";
        uploadSummary.textContent = "Tunggu sampai pemeriksaan semua file selesai.";
      } else if (totalSize > maximumTotalSize) {
        uploadSummary.dataset.state = "rejected";
        uploadSummary.textContent = "Total ukuran file melebihi 25 MB. Pilih file yang lebih kecil.";
      } else {
        ready = true;
        uploadSummary.dataset.state = "accepted";
        uploadSummary.textContent = `Dokumen siap diperiksa server. Total ukuran: ${readableFileSize(totalSize)} dari maksimal 25 MB.`;
      }

      return ready;
    }

    function validateDocumentInput(fileInput) {
      const field = fileInput.dataset.profileDocumentField;
      const file = fileInput.files && fileInput.files[0];
      const hasSavedFile = "1" === fileInput.dataset.hasSaved;

      if (!file) {
        setDocumentStatus(
          field,
          hasSavedFile ? "saved" : "idle",
          hasSavedFile
            ? `${"resume" === field ? "CV" : "Portofolio"} sudah tersimpan.`
            : "resume" === field
              ? "Pilih CV untuk melanjutkan pendaftaran."
              : "Opsional: pilih portofolio jika ada.",
        );
        return;
      }

      if (0 === file.size) {
        fileInput.value = "";
        setDocumentStatus(field, "rejected", "File ditolak: file kosong atau tidak dapat dibaca.");
        return;
      }
      if (file.size > maximumDocumentSize) {
        fileInput.value = "";
        setDocumentStatus(field, "rejected", "File ditolak: ukuran melebihi 10 MB.");
        return;
      }

      const extension = file.name.split(".").pop().toLowerCase();
      const rules = {
        resume: {
          extensions: ["pdf", "doc", "docx"],
          mimeTypes: [
            "application/pdf",
            "application/msword",
            "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
          ],
          label: "CV",
        },
        portfolio: {
          extensions: ["pdf", "doc", "docx", "jpg", "jpeg", "png"],
          mimeTypes: [
            "application/pdf",
            "application/msword",
            "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
            "image/jpeg",
            "image/png",
          ],
          label: "Portofolio",
        },
      }[field];

      if (
        !rules ||
        !rules.extensions.includes(extension) ||
        (file.type && !rules.mimeTypes.includes(file.type))
      ) {
        fileInput.value = "";
        setDocumentStatus(
          field,
          "rejected",
          `${rules ? rules.label : "File"} ditolak: format file tidak didukung.`,
        );
        return;
      }

      setDocumentStatus(
        field,
        "accepted",
        `${rules.label} diterima: ${file.name} (${readableFileSize(file.size)}).`,
      );
    }

    function releasePreviewObjectUrl() {
      if (previewObjectUrl) {
        URL.revokeObjectURL(previewObjectUrl);
        previewObjectUrl = "";
      }
    }

    function restoreSavedPreview() {
      releasePreviewObjectUrl();
      preview.onload = null;
      preview.onerror = null;
      if (savedPhotoUrl) {
        preview.src = savedPhotoUrl;
        preview.hidden = false;
      } else {
        preview.removeAttribute("src");
        preview.hidden = true;
      }
    }

    function rejectSelectedPhoto(message) {
      input.value = "";
      validationState = "rejected";
      restoreSavedPreview();
      setPhotoStatus("rejected", message);
    }

    input.addEventListener("change", function validateProfilePhoto() {
      const file = input.files && input.files[0];
      if (!file) {
        validationState = savedPhotoUrl ? "saved" : "idle";
        restoreSavedPreview();
        setPhotoStatus(
          validationState,
          savedPhotoUrl
            ? "Foto profil saat ini tersimpan."
            : "Pilih foto JPG atau PNG, maksimal 5 MB.",
        );
        return;
      }

      if (0 === file.size) {
        rejectSelectedPhoto("Foto ditolak: file kosong atau tidak dapat dibaca.");
        return;
      }
      if (file.size > maximumPhotoSize) {
        rejectSelectedPhoto("Foto ditolak: ukuran melebihi 5 MB. Pilih foto yang lebih kecil.");
        return;
      }

      const isJpegName = /\.jpe?g$/i.test(file.name);
      const isPngName = /\.png$/i.test(file.name);
      const matchesAllowedType = !file.type
        ? isJpegName || isPngName
        : ("image/jpeg" === file.type && isJpegName)
          || ("image/png" === file.type && isPngName);
      if (!matchesAllowedType) {
        rejectSelectedPhoto("Foto ditolak: gunakan gambar JPG atau PNG.");
        return;
      }
      if (typeof URL === "undefined" || typeof URL.createObjectURL !== "function") {
        rejectSelectedPhoto("Pratinjau foto tidak didukung browser ini. Coba browser lain.");
        return;
      }

      restoreSavedPreview();
      validationState = "checking";
      setPhotoStatus("checking", "Memeriksa gambar...");
      previewObjectUrl = URL.createObjectURL(file);
      const selectedPreviewUrl = previewObjectUrl;
      preview.onload = function acceptProfilePhoto() {
        if (selectedPreviewUrl !== previewObjectUrl) {
          return;
        }
        validationState = "accepted";
        const readableSize = file.size < 1024 * 1024
          ? `${(file.size / 1024).toFixed(1)} KB`
          : `${(file.size / (1024 * 1024)).toFixed(2)} MB`;
        setPhotoStatus(
          "accepted",
          `Foto diterima: ${file.name} (${readableSize}). Siap diunggah.`,
        );
      };
      preview.onerror = function rejectUnreadableProfilePhoto() {
        if (selectedPreviewUrl === previewObjectUrl) {
          rejectSelectedPhoto("Foto ditolak: file tidak dapat dibaca sebagai gambar. Pilih foto lain.");
        }
      };
      preview.src = selectedPreviewUrl;
      preview.hidden = false;
    });

    if (form) {
      form.addEventListener("submit", function preventUnverifiedPhotoUpload(event) {
        if (input.files && input.files.length && "accepted" !== validationState) {
          event.preventDefault();
          setPhotoStatus(
            validationState,
            "checking" === validationState
              ? "Tunggu sampai pemeriksaan foto selesai."
              : "Foto belum diterima. Pilih gambar JPG atau PNG maksimal 5 MB.",
          );
          input.focus();
        }
      });

      documentInputs.forEach((fileInput) => {
        fileInput.addEventListener("change", function validateApplicantDocument() {
          validateDocumentInput(fileInput);
        });
        if (fileInput.files && fileInput.files.length) {
          validateDocumentInput(fileInput);
        }
      });
      form.addEventListener("submit", function preventInvalidApplicantDocuments(event) {
        if (!updateUploadSummary()) {
          event.preventDefault();
          const invalidDocument = documentInputs.find((fileInput) => {
            const fieldStatus = form.querySelector(
              `[data-profile-document-status="${fileInput.dataset.profileDocumentField}"]`,
            );
            return fieldStatus && "rejected" === fieldStatus.dataset.state;
          });
          if (invalidDocument) {
            invalidDocument.focus();
          } else if (uploadSummary && "rejected" === uploadSummary.dataset.state) {
            uploadSummary.focus();
          } else {
            input.focus();
          }
        }
      });
    }

    if (input.files && input.files.length) {
      input.dispatchEvent(new Event("change", { bubbles: true }));
    } else {
      updateUploadSummary();
    }
  }

  function updateProfileRowNumbers(section) {
    const rows = section.querySelectorAll("[data-profile-row]");
    const collection = section.dataset.profileCollection;
    const isTable = Boolean(section.querySelector("table"));
    const label = "social_media" === collection ? "Media Sosial" : (isTable ? "" : "Pengalaman");
    rows.forEach(function numberProfileRow(row, index) {
      const number = row.querySelector("[data-row-number]");
      if (number) {
        number.textContent = label ? `${label} ${index + 1}` : String(index + 1);
      }
    });
    const addButton = section.querySelector("[data-add-profile-row]");
    if (addButton && "1" !== addButton.dataset.profileReadonly) {
      const maximum = Number(addButton.dataset.maxProfileRows || 0);
      addButton.disabled = maximum > 0 && rows.length >= maximum;
    }
  }

  function setupApplicantAccountMenu() {
    const menu = document.querySelector("[data-account-menu]");
    if (!menu) {
      return;
    }

    const toggle = menu.querySelector("[data-account-menu-toggle]");
    const panel = menu.querySelector("[data-account-menu-panel]");
    if (!toggle || !panel) {
      return;
    }

    const setOpen = function setAccountMenuOpen(isOpen) {
      panel.hidden = !isOpen;
      toggle.setAttribute("aria-expanded", String(isOpen));
    };

    toggle.addEventListener("click", function toggleAccountMenu() {
      setOpen(panel.hidden);
    });
    document.addEventListener("click", function closeAccountMenu(event) {
      if (!menu.contains(event.target)) {
        setOpen(false);
      }
    });
    document.addEventListener("keydown", function closeAccountMenuOnEscape(event) {
      if ("Escape" === event.key) {
        setOpen(false);
        toggle.focus();
      }
    });
  }

  function setupPsychologicalTestProcessing() {
    const processingCard = document.querySelector("[data-psych-processing]");
    if (!processingCard) {
      return;
    }

    const nextUrl = processingCard.dataset.nextUrl;
    const progressBar = processingCard.querySelector(
      "[data-psych-progress-bar]",
    );
    const progressValue = processingCard.querySelector(
      "[data-psych-progress-value]",
    );
    const progressTrack = processingCard.querySelector('[role="progressbar"]');
    if (!nextUrl || !progressBar || !progressValue || !progressTrack) {
      return;
    }

    let progress = 0;
    const updateProgress = function updateProgress() {
      progress = Math.min(progress + 1, 100);
      progressBar.style.width = `${progress}%`;
      progressValue.textContent = `${progress}%`;
      progressTrack.setAttribute("aria-valuenow", String(progress));

      if (progress < 100) {
        window.setTimeout(updateProgress, 35);
        return;
      }

      window.setTimeout(function advancePsychologicalTest() {
        window.location.href = nextUrl;
      }, 500);
    };

    updateProgress();
  }

  function setupPsychometricAssessments() {
    setupIqAssessment();
    setupPauliAssessment();
    setupPersonalityAssessment();
  }

  function setupIqAssessment() {
    const root = document.querySelector("[data-iq-assessment]");
    if (!root) {
      return;
    }

    const form = root.querySelector("[data-iq-form]");
    const status = root.querySelector("[data-iq-save-status]");
    const timer = document.querySelector("[data-iq-timer]");
    if (!form || !status || !timer) {
      return;
    }

    const questions = [...form.querySelectorAll("[data-iq-question]")];
    const questionButtons = [...root.querySelectorAll("[data-exam-question-nav]")];
    const previousButton = root.querySelector("[data-exam-previous]");
    const nextButton = root.querySelector("[data-exam-next]");
    const finishButton = root.querySelector("[data-exam-finish]");
    const questionCounter = document.querySelector("[data-exam-question-counter]");
    const answeredCount = root.querySelector("[data-exam-answered-count]");
    const savedQuestions = new Set(
      questions
        .filter((question) => question.querySelector("[data-iq-answer]:checked"))
        .map((question) => question.dataset.iqQuestion || ""),
    );
    let currentIndex = Math.min(
      Math.max(0, Number(root.dataset.currentIndex || 0)),
      Math.max(0, questions.length - 1),
    );
    const updateProgress = function updateProgress() {
      const answered = savedQuestions.size;
      if (answeredCount) {
        answeredCount.textContent = String(answered);
      }
      questionButtons.forEach(function updateQuestionButton(button) {
        const index = Number(button.dataset.examQuestionNav);
        const questionId = questions[index]?.dataset.iqQuestion || "";
        const isAnswered = savedQuestions.has(questionId);
        button.classList.toggle("is-answered", isAnswered);
        button.classList.toggle("is-current", index === currentIndex);
        if (index === currentIndex) {
          button.setAttribute("aria-current", "step");
        } else {
          button.removeAttribute("aria-current");
        }
      });
    };
    const showQuestion = function showIqQuestion(index) {
      if (index < 0 || index >= questions.length) {
        return;
      }
      currentIndex = index;
      questions.forEach(function toggleQuestion(question, questionIndex) {
        question.hidden = questionIndex !== currentIndex;
      });
      if (previousButton) {
        previousButton.disabled = 0 === currentIndex;
      }
      if (nextButton) {
        nextButton.hidden = currentIndex === questions.length - 1;
      }
      if (finishButton) {
        finishButton.hidden = currentIndex !== questions.length - 1;
      }
      if (questionCounter) {
        questionCounter.textContent = `${currentIndex + 1} / ${questions.length}`;
      }
      updateProgress();
    };
    let saveQueue = Promise.resolve();
    const saveQuestion = function saveQuestion(question) {
      const inputs = question.querySelectorAll("[data-iq-answer]:checked");
      const values = new URLSearchParams();
      values.set("action", "recruitment_iq_save_answer");
      values.set("nonce", root.dataset.saveNonce || "");
      values.set("question_id", question.dataset.iqQuestion || "");
      const hasAnswer = inputs.length > 0;
      inputs.forEach(function appendAnswer(input, index) {
        values.set(`selected_answers[${index}]`, input.value);
      });
      status.textContent = "Menyimpan jawaban...";
      saveQueue = saveQueue
        .catch(function continueAfterPreviousSaveFailure() {})
        .then(function sendAnswer() {
          return postAssessment(root.dataset.ajaxUrl, values);
        })
        .then(function savedAnswer() {
          const questionId = question.dataset.iqQuestion || "";
          if (hasAnswer) {
            savedQuestions.add(questionId);
          } else {
            savedQuestions.delete(questionId);
          }
          status.textContent = "Jawaban tersimpan.";
          status.removeAttribute("data-save-error");
          updateProgress();
        })
        .catch(function reportSaveError(error) {
          status.textContent = error.message;
          status.setAttribute("data-save-error", "true");
          throw error;
        });
      return saveQueue;
    };

    root.addEventListener("change", function saveIqAnswer(event) {
      if (!event.target.matches("[data-iq-answer]")) {
        return;
      }
      const question = event.target.closest("[data-iq-question]");
      if (!question) {
        return;
      }
      if (
        event.target.checked &&
        question.querySelectorAll("[data-iq-answer]:checked").length >
          Number(question.dataset.maxSelect || 1)
      ) {
        event.target.checked = false;
        status.textContent = `Pilih paling banyak ${question.dataset.maxSelect || 1} jawaban untuk soal ini.`;
        return;
      }
      const questionIndex = Number(question.dataset.questionIndex);
      savedQuestions.delete(question.dataset.iqQuestion || "");
      updateProgress();
      const shouldAdvance = event.target.checked;
      saveQuestion(question)
        .then(function moveAfterSavedAnswer() {
          if (shouldAdvance && currentIndex === questionIndex) {
            if (questionIndex === questions.length - 1) {
              return;
            }
            showQuestion(questionIndex + 1);
          }
        })
        .catch(function keepSaveErrorVisible() {});
    });

    form.addEventListener("submit", function waitForIqSaves(event) {
      event.preventDefault();
      if (finishButton) {
        finishButton.disabled = true;
        finishButton.textContent = "Memuat subtes berikutnya...";
      }
      status.textContent = "Menyimpan jawaban subtes...";
      saveQueue
        .then(async function submitIqForm() {
          try {
            const formData = new FormData(form);
            const actionUrl = form.action || window.location.href;
            const response = await fetch(actionUrl, {
              method: "POST",
              body: formData,
              credentials: "same-origin",
            });
            const html = await response.text();
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, "text/html");

            const completeCard = doc.querySelector(".daw-psych-test-card--complete");
            const newExamLayout = doc.querySelector(".daw-exam-layout");

            if (completeCard || !newExamLayout) {
              window.location.href = response.url || window.location.href;
              return;
            }

            const oldBar = document.querySelector(".daw-exam-bar");
            const newBar = doc.querySelector(".daw-exam-bar");
            if (oldBar && newBar) {
              oldBar.innerHTML = newBar.innerHTML;
            }

            const oldPrimary = document.querySelector(".daw-exam-primary");
            const newPrimary = doc.querySelector(".daw-exam-primary");
            if (oldPrimary && newPrimary) {
              oldPrimary.innerHTML = newPrimary.innerHTML;
            }

            setupIqAssessment();
            window.scrollTo({ top: 0, behavior: "smooth" });
          } catch (_) {
            HTMLFormElement.prototype.submit.call(form);
          }
        })
        .catch(function keepSubmitBlockedAfterSaveFailure() {
          if (finishButton) {
            finishButton.disabled = false;
            finishButton.textContent = "Selesaikan subtes \u2192";
          }
        });
    });

    root.addEventListener("click", function navigateIqQuestions(event) {
      const navButton = event.target.closest("[data-exam-question-nav]");
      if (navButton) {
        showQuestion(Number(navButton.dataset.examQuestionNav));
        return;
      }
      if (event.target.closest("[data-exam-previous]")) {
        showQuestion(currentIndex - 1);
      } else if (event.target.closest("[data-exam-next]")) {
        showQuestion(currentIndex + 1);
      }
    });

    showQuestion(currentIndex);
    const deadline = Number(root.dataset.deadline || 0);
    const updateTimer = function updateIqTimer() {
      const remaining = Math.max(0, deadline - Math.floor(Date.now() / 1000));
      const minutes = Math.floor(remaining / 60);
      const seconds = remaining % 60;
      timer.textContent = `${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;
      if (remaining === 0) {
        form.requestSubmit();
      } else {
        window.setTimeout(updateTimer, 1000);
      }
    };
    updateTimer();
  }

  function setupPauliAssessment() {
    const root = document.querySelector("[data-pauli-assessment]");
    if (!root) {
      return;
    }

    const form = root.querySelector("[data-pauli-assessment-form]");
    const payload = root.querySelector("[data-pauli-answer-payload]");
    const status = root.querySelector("[data-pauli-save-status]");
    const segmentTimer = root.querySelector("[data-pauli-segment-timer]");
    const totalTimer = root.querySelector("[data-pauli-total-timer]");
    const currentAnswer = root.querySelector("[data-pauli-current-answer]");
    const previousAnswer = root.querySelector("[data-pauli-previous]");
    const leftNumber = root.querySelector("[data-pauli-left]");
    const rightNumber = root.querySelector("[data-pauli-right]");
    const correctCount = root.querySelector("[data-pauli-correct]");
    const incorrectCount = root.querySelector("[data-pauli-incorrect]");
    const answeredCount = root.querySelector("[data-pauli-answered]");
    const numberSequence = (root.dataset.numberSequence || "")
      .split(",")
      .map(function parsePauliNumber(value) {
        return Number(value);
      });
    const answerWidth = Number(root.dataset.answerWidth || 1);
    const answerPlaceholder = "-".repeat(answerWidth);
    if (
      !form ||
      !payload ||
      !status ||
      !currentAnswer ||
      !leftNumber ||
      !rightNumber ||
      !root.dataset.numberSequence ||
      ![1, 3].includes(answerWidth) ||
      payload.value.length % answerWidth !== 0
    ) {
      return;
    }

    const answers = [];
    for (let index = 0; index < payload.value.length; index += answerWidth) {
      answers.push(payload.value.slice(index, index + answerWidth));
    }
    const answerLimit = answers.length;
    let cursor = Number(root.dataset.cursor || 0);
    let correct = Number(root.dataset.correct || 0);
    let incorrect = Number(root.dataset.incorrect || 0);
    let saveTimer = 0;
    let version = 0;
    let savedVersion = 0;
    let queuedVersion = 0;
    let saveQueue = Promise.resolve();
    let boundarySaveStarted = false;
    const setAnswerControlsDisabled = function setAnswerControlsDisabled(disabled) {
      root
        .querySelectorAll("[data-pauli-key], [data-pauli-clear], [data-pauli-confirm]")
        .forEach(function setDisabled(button) {
          button.disabled = disabled;
        });
    };
    const updateProblem = function updateProblem() {
      while (cursor < answerLimit && answers[cursor] !== answerPlaceholder) {
        cursor += 1;
      }
      root.dataset.cursor = String(cursor);
      currentAnswer.value = "";
      if (cursor >= answerLimit || cursor + 1 >= numberSequence.length) {
        leftNumber.textContent = "—";
        rightNumber.textContent = "—";
        status.textContent = "Lajur ini selesai. Tunggu aba-aba untuk lajur berikutnya.";
        setAnswerControlsDisabled(true);
        return;
      }
      leftNumber.textContent = String(numberSequence[cursor]);
      rightNumber.textContent = String(numberSequence[cursor + 1]);
      if (previousAnswer) {
        previousAnswer.textContent = cursor > 0 ? String(Number(answers[cursor - 1])) : "—";
      }
      setAnswerControlsDisabled(false);
    };
    const saveColumn = function saveColumn() {
      const submittedVersion = version;
      queuedVersion = Math.max(queuedVersion, submittedVersion);
      const body = new URLSearchParams({
        action: "recruitment_pauli_save_column",
        nonce: root.dataset.saveNonce || "",
        segment: root.dataset.segment || "",
        answers: answers.join(""),
      });
      status.textContent = "Menyimpan jawaban...";
      saveQueue = saveQueue
        .catch(function continueAfterPreviousSaveFailure() {})
        .then(function sendColumn() {
          return postAssessment(root.dataset.ajaxUrl, body);
        })
        .then(function savedColumn() {
          savedVersion = Math.max(savedVersion, submittedVersion);
          status.textContent = "Jawaban tersimpan.";
        })
        .catch(function reportColumnError(error) {
          queuedVersion = savedVersion;
          status.textContent = error.message;
          throw error;
        });
      return saveQueue;
    };

    const scheduleSave = function scheduleSave() {
      window.clearTimeout(saveTimer);
      if (version - savedVersion >= 10 && version > queuedVersion) {
        saveColumn().catch(function keepFailureVisible() {});
        return;
      }
      saveTimer = window.setTimeout(function persistPauliColumn() {
        if (version > savedVersion && version > queuedVersion) {
          saveColumn().catch(function keepFailureVisible() {});
        }
      }, 2500);
    };
    const enterDigit = function enterPauliDigit(digit) {
      if (currentAnswer.value.length < answerWidth) {
        currentAnswer.value += digit;
      }
    };
    const acceptAnswer = function acceptAnswer() {
      if (!/^[0-9]{1,3}$/.test(currentAnswer.value) || cursor >= answerLimit) {
        return;
      }
      const answer = currentAnswer.value.padStart(answerWidth, "0");
      answers[cursor] = answer;
      payload.value = answers.join("");
      const expected = numberSequence[cursor] + numberSequence[cursor + 1];
      const enteredValue = Number(currentAnswer.value);
      if (enteredValue === expected || enteredValue === expected % 10) {
        correct += 1;
      } else {
        incorrect += 1;
      }
      cursor += 1;
      version += 1;
      root.dataset.cursor = String(cursor);
      root.dataset.correct = String(correct);
      root.dataset.incorrect = String(incorrect);
      if (correctCount) {
        correctCount.textContent = String(correct);
      }
      if (incorrectCount) {
        incorrectCount.textContent = String(incorrect);
      }
      if (answeredCount) {
        answeredCount.textContent = String(correct + incorrect);
      }
      status.textContent = "Jawaban diterima.";
      updateProblem();
      scheduleSave();
    };

    root.addEventListener("click", function handlePauliKeypad(event) {
      const key = event.target.closest("[data-pauli-key]");
      if (key) {
        if (!key.disabled) {
          enterDigit(key.dataset.pauliKey || "");
        }
        return;
      }
      if (event.target.closest("[data-pauli-clear]")) {
        currentAnswer.value = "";
        return;
      }
      if (event.target.closest("[data-pauli-confirm]")) {
        acceptAnswer();
      }
    });
    root.addEventListener("keydown", function handlePauliKeyboard(event) {
      if (/^[0-9]$/.test(event.key)) {
        event.preventDefault();
        enterDigit(event.key);
      } else if ("Backspace" === event.key) {
        event.preventDefault();
        currentAnswer.value = currentAnswer.value.slice(0, -1);
      } else if ("Enter" === event.key) {
        event.preventDefault();
        acceptAnswer();
      }
    });
    form.addEventListener("submit", function preventPauliFormSubmit(event) {
      event.preventDefault();
      acceptAnswer();
    });

    const segmentDeadline = Number(root.dataset.segmentDeadline || 0);
    const totalDeadline = Number(root.dataset.deadline || 0);
    const formatRemaining = function formatRemaining(deadline) {
      const remaining = Math.max(0, deadline - Math.floor(Date.now() / 1000));
      const minutes = Math.floor(remaining / 60);
      const seconds = remaining % 60;
      return `${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;
    };
    const refreshAtBoundary = function refreshPauliColumn() {
      if (segmentTimer) {
        segmentTimer.textContent = formatRemaining(segmentDeadline);
      }
      if (totalTimer) {
        totalTimer.textContent = formatRemaining(totalDeadline);
      }
      if (segmentDeadline <= Math.floor(Date.now() / 1000)) {
        setAnswerControlsDisabled(true);
        if (!boundarySaveStarted) {
          boundarySaveStarted = true;
          window.clearTimeout(saveTimer);
          saveColumn()
            .then(function reloadAfterSave() {
              window.location.reload();
            })
            .catch(function retryBoundarySave(error) {
              if (409 === error.status) {
                window.location.reload();
                return;
              }
              boundarySaveStarted = false;
              window.setTimeout(refreshAtBoundary, 2500);
            });
        }
        return;
      }
      window.setTimeout(refreshAtBoundary, 1000);
    };
    refreshAtBoundary();
    updateProblem();
  }

  function setupPersonalityAssessment() {
    const root = document.querySelector("[data-personality-assessment]");
    if (!root) {
      return;
    }

    const form = root.querySelector("[data-personality-form]");
    const status = root.querySelector("[data-personality-save-status]");
    if (!form || !status) {
      return;
    }

    const questions = [...form.querySelectorAll("[data-personality-question]")];
    const questionButtons = [...root.querySelectorAll("[data-exam-question-nav]")];
    const previousButton = root.querySelector("[data-exam-previous]");
    const nextButton = root.querySelector("[data-exam-next]");
    const finishButton = root.querySelector("[data-exam-finish]");
    const questionCounter = document.querySelector("[data-exam-question-counter]");
    const answeredCount = root.querySelector("[data-exam-answered-count]");
    const isAnswered = function isPersonalityQuestionAnswered(question) {
      const selected = [...question.querySelectorAll("[data-personality-answer]:checked")];
      if ("disc" === root.dataset.testKey) {
        const most = selected.find((input) => "most" === input.dataset.answerPart);
        const least = selected.find((input) => "least" === input.dataset.answerPart);
        return Boolean(most && least && most.value !== least.value);
      }
      return selected.some((input) => "choice" === input.dataset.answerPart);
    };
    const savedQuestions = new Set();
    questions.forEach(function trackExistingAnswer(question) {
      if (isAnswered(question)) {
        savedQuestions.add(question.dataset.personalityQuestion || "");
      }
    });
    let currentIndex = Math.min(
      Math.max(0, Number(root.dataset.currentIndex || 0)),
      Math.max(0, questions.length - 1),
    );
    const updateNavigation = function updatePersonalityNavigation() {
      if (answeredCount) {
        answeredCount.textContent = String(savedQuestions.size);
      }
      questionButtons.forEach(function updateQuestionButton(button) {
        const index = Number(button.dataset.examQuestionNav);
        const questionId = questions[index]?.dataset.personalityQuestion || "";
        button.classList.toggle("is-answered", savedQuestions.has(questionId));
        button.classList.toggle("is-current", index === currentIndex);
        if (index === currentIndex) {
          button.setAttribute("aria-current", "step");
        } else {
          button.removeAttribute("aria-current");
        }
      });
      if (finishButton) {
        finishButton.disabled = savedQuestions.size !== questions.length;
      }
    };
    const showQuestion = function showPersonalityQuestion(index) {
      if (index < 0 || index >= questions.length) {
        return;
      }
      currentIndex = index;
      questions.forEach(function toggleQuestion(question, questionIndex) {
        question.hidden = questionIndex !== currentIndex;
      });
      if (previousButton) {
        previousButton.disabled = 0 === currentIndex;
      }
      if (nextButton) {
        nextButton.hidden = currentIndex === questions.length - 1;
      }
      if (finishButton) {
        finishButton.hidden = currentIndex !== questions.length - 1;
      }
      if (questionCounter) {
        questionCounter.textContent = `${currentIndex + 1} / ${questions.length}`;
      }
      updateNavigation();
    };
    let saveQueue = Promise.resolve();
    const saveQuestion = function saveQuestion(question) {
      const questionId = question.dataset.personalityQuestion || "";
      const values = new URLSearchParams({
        action: "recruitment_personality_save_answer",
        nonce: root.dataset.saveNonce || "",
        test: root.dataset.testKey || "",
        question_id: questionId,
      });
      question
        .querySelectorAll("[data-personality-answer]:checked")
        .forEach(function appendPersonalityAnswer(input) {
          values.set(`answer[${input.dataset.answerPart}]`, input.value);
        });
      status.textContent = "Menyimpan jawaban...";
      saveQueue = saveQueue
        .catch(function continueAfterPreviousSaveFailure() {})
        .then(function sendPersonalityAnswer() {
          return postAssessment(root.dataset.ajaxUrl, values);
        })
        .then(function savedPersonalityAnswer() {
          savedQuestions.add(questionId);
          status.textContent = "Jawaban tersimpan.";
          updateNavigation();
        })
        .catch(function reportPersonalityError(error) {
          status.textContent = error.message;
          throw error;
        });
      return saveQueue;
    };

    root.addEventListener("change", function schedulePersonalitySave(event) {
      if (!event.target.matches("[data-personality-answer]")) {
        return;
      }
      const question = event.target.closest("[data-personality-question]");
      if (!question) {
        return;
      }
      if ("disc" === root.dataset.testKey) {
        const selected = [...question.querySelectorAll("[data-personality-answer]:checked")];
        const most = selected.find((input) => "most" === input.dataset.answerPart);
        const least = selected.find((input) => "least" === input.dataset.answerPart);
        if (!most || !least) {
          savedQuestions.delete(question.dataset.personalityQuestion || "");
          updateNavigation();
          status.textContent = "Pilih satu pernyataan paling menggambarkan dan satu paling tidak menggambarkan.";
          return;
        }
        if (most.value === least.value) {
          savedQuestions.delete(question.dataset.personalityQuestion || "");
          updateNavigation();
          status.textContent = "Pilihan paling dan paling tidak harus berbeda.";
          return;
        }
      }
      const questionIndex = Number(question.dataset.questionIndex);
      savedQuestions.delete(question.dataset.personalityQuestion || "");
      updateNavigation();
      saveQuestion(question)
        .then(function moveAfterSavedPersonalityAnswer() {
          if (currentIndex !== questionIndex) {
            return;
          }
          if (questionIndex === questions.length - 1) {
            form.requestSubmit();
            return;
          }
          showQuestion(questionIndex + 1);
        })
        .catch(function keepPersonalitySaveErrorVisible() {});
    });

    form.addEventListener("submit", function waitForPersonalitySaves(event) {
      event.preventDefault();
      saveQueue
        .then(function submitPersonalityForm() {
          HTMLFormElement.prototype.submit.call(form);
        })
        .catch(function keepPersonalitySubmitBlocked() {});
    });

    root.addEventListener("click", function navigatePersonalityQuestions(event) {
      const navButton = event.target.closest("[data-exam-question-nav]");
      if (navButton) {
        showQuestion(Number(navButton.dataset.examQuestionNav));
        return;
      }
      if (event.target.closest("[data-exam-previous]")) {
        showQuestion(currentIndex - 1);
      } else if (event.target.closest("[data-exam-next]")) {
        showQuestion(currentIndex + 1);
      }
    });

    const reminderMinutes = Number(root.dataset.reminderMinutes || 0);
    const startedAt = Number(root.dataset.startedAt || 0);
    const elapsed = document.querySelector("[data-personality-elapsed]");
    const reminder = root.querySelector("[data-personality-reminder]");
    if (elapsed && startedAt) {
      const updateElapsed = function updateElapsedTime() {
        const seconds = Math.max(0, Math.floor(Date.now() / 1000) - startedAt);
        elapsed.textContent = `${String(Math.floor(seconds / 60)).padStart(2, "0")}:${String(seconds % 60).padStart(2, "0")}`;
        if (reminder && reminderMinutes && seconds >= reminderMinutes * 60) {
          reminder.hidden = false;
          reminder.textContent = `Pengingat: standar waktu pengerjaan ${reminderMinutes} menit telah tercapai. Anda dapat melanjutkan hingga seluruh soal selesai.`;
        }
        window.setTimeout(updateElapsed, 1000);
      };
      updateElapsed();
    }
    showQuestion(currentIndex);
  }

  async function postAssessment(url, body) {
    if (!url) {
      throw new Error("Alamat penyimpanan jawaban tidak tersedia.");
    }
    const response = await fetch(url, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString(),
    });
    const result = await response.json();
    if (!response.ok || !result.success) {
      const error = new Error(
        result.data && result.data.message
          ? result.data.message
          : "Jawaban gagal disimpan. Periksa koneksi lalu coba lagi.",
      );
      error.status = response.status;
      throw error;
    }
    return result;
  }

  function setupPsychotestProctoring() {
    const identityCapture = document.querySelector("[data-proctoring-identity]");
    if (identityCapture) {
      const video = identityCapture.querySelector(
        "[data-proctoring-identity-video]",
      );
      const canvas = identityCapture.querySelector(
        "[data-proctoring-identity-canvas]",
      );
      const previewImg = identityCapture.querySelector(
        "[data-proctoring-identity-preview]",
      );
      const placeholder = identityCapture.querySelector(
        "[data-proctoring-placeholder]",
      );
      const overlay = identityCapture.querySelector(
        "[data-proctoring-overlay]",
      );
      const hud = identityCapture.querySelector(
        "[data-proctoring-hud]",
      );
      const hudFace = identityCapture.querySelector(
        "[data-hud-face]",
      );
      const hudFaceText = identityCapture.querySelector(
        "[data-hud-face-text]",
      );
      const hudCard = identityCapture.querySelector(
        "[data-hud-card]",
      );
      const hudCardText = identityCapture.querySelector(
        "[data-hud-card-text]",
      );
      const frameFace = identityCapture.querySelector(
        "[data-frame-face]",
      );
      const labelFace = identityCapture.querySelector(
        "[data-label-face]",
      );
      const frameCard = identityCapture.querySelector(
        "[data-frame-card]",
      );
      const labelCard = identityCapture.querySelector(
        "[data-label-card]",
      );
      const previewBadge = identityCapture.querySelector(
        "[data-proctoring-preview-badge]",
      );
      const countdownEl = identityCapture.querySelector(
        "[data-proctoring-countdown]",
      );
      const countdownNumberEl = identityCapture.querySelector(
        "[data-countdown-number]",
      );
      const flashEl = identityCapture.querySelector(
        "[data-proctoring-flash]",
      );
      const startButton = identityCapture.querySelector(
        "[data-proctoring-identity-start]",
      );
      const captureButton = identityCapture.querySelector(
        "[data-proctoring-identity-capture]",
      );
      const confirmGroup = identityCapture.querySelector(
        "[data-proctoring-identity-confirm-group]",
      );
      const retakeButton = identityCapture.querySelector(
        "[data-proctoring-identity-retake]",
      );
      const confirmSubmitButton = identityCapture.querySelector(
        "[data-proctoring-identity-confirm-submit]",
      );
      const manualButton = document.querySelector(
        "[data-proctoring-identity-manual]",
      );
      const form = document.querySelector("[data-proctoring-identity-form]");
      const actionInput = form?.querySelector(
        "[data-proctoring-identity-action]",
      );
      const status = identityCapture.querySelector(
        "[data-proctoring-identity-status]",
      );
      const error = form?.querySelector("[data-proctoring-identity-error]");
      let stream = null;
      let capturedBlob = null;
      let detectionTimer = null;
      let faceDetected = false;
      let cardDetected = false;
      let steadyDetectionFrames = 0;
      let isCapturing = false;
      const REQUIRED_STEADY_FRAMES = 3;

      // Offscreen canvas untuk analisa deteksi realtime
      const analyzeCanvas = document.createElement("canvas");
      analyzeCanvas.width = 320;
      analyzeCanvas.height = 240;
      const analyzeCtx = analyzeCanvas.getContext("2d", { willReadFrequently: true });

      async function takePhoto() {
        if (isCapturing || !stream || !video || !video.videoWidth || !video.videoHeight) {
          return;
        }
        isCapturing = true;
        stopDetectionLoop();

        if (countdownEl) countdownEl.style.display = "none";
        if (flashEl) {
          flashEl.style.display = "block";
          window.setTimeout(() => {
            flashEl.style.display = "none";
          }, 350);
        }

        if (captureButton) captureButton.disabled = true;
        if (error) error.hidden = true;

        const scale = Math.min(1, 1600 / video.videoWidth);
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        canvas
          .getContext("2d")
          .drawImage(video, 0, 0, canvas.width, canvas.height);

        const image = await new Promise((resolve) =>
          canvas.toBlob(resolve, "image/jpeg", 0.9)
        );
        if (!image) {
          isCapturing = false;
          if (captureButton) captureButton.disabled = false;
          if (status) status.textContent = "Foto gagal dibuat. Silakan coba kembali.";
          startDetectionLoop();
          return;
        }

        capturedBlob = image;
        if (previewImg) {
          previewImg.src = URL.createObjectURL(image);
          previewImg.hidden = false;
          previewImg.style.display = "block";
          previewImg.classList.add("is-shown");
        }
        if (previewBadge) {
          previewBadge.style.display = "block";
        }
        video.hidden = true;
        video.style.display = "none";
        if (overlay) {
          overlay.hidden = true;
          overlay.style.display = "none";
        }
        if (hud) {
          hud.style.display = "none";
        }
        if (captureButton) captureButton.style.display = "none";
        if (confirmGroup) confirmGroup.style.display = "flex";
        if (confirmSubmitButton) confirmSubmitButton.disabled = false;
        if (retakeButton) retakeButton.disabled = false;
        if (status) {
          status.textContent =
            "Foto berhasil diambil! Periksa kejelasan foto di atas, lalu tekan konfirmasi untuk lanjut ke tes.";
        }
      }

      async function runRealtimeDetection() {
        if (isCapturing || !stream || !video || video.hidden || !video.videoWidth || !video.videoHeight) {
          return;
        }

        try {
          // Mirror gambar saat analisis agar koordinat kiri & kanan 100% cocok dengan tampilan webcam mirrored pengguna
          analyzeCtx.save();
          analyzeCtx.translate(320, 0);
          analyzeCtx.scale(-1, 1);
          analyzeCtx.drawImage(video, 0, 0, 320, 240);
          analyzeCtx.restore();

          // 1. Deteksi Wajah (Area Kiri Layar Pengguna: x: 15..155, y: 25..215)
          let isFaceFound = false;
          if ("FaceDetector" in window) {
            try {
              const fd = new window.FaceDetector({ fastMode: true, maxDetectedFaces: 3 });
              const detectedFaces = await fd.detect(analyzeCanvas);
              if (detectedFaces && detectedFaces.length > 0) {
                for (const f of detectedFaces) {
                  const cx = f.boundingBox.x + f.boundingBox.width / 2;
                  if (cx >= 10 && cx <= 165 && f.boundingBox.width >= 35 && f.boundingBox.height >= 35) {
                    isFaceFound = true;
                    break;
                  }
                }
              }
            } catch (_) {}
          }

          if (!isFaceFound) {
            const faceW = 120;
            const faceH = 160;
            const faceData = analyzeCtx.getImageData(25, 35, faceW, faceH).data;
            let skinPixels = 0;
            let sampledFace = 0;
            for (let i = 0; i < faceData.length; i += 16) {
              const r = faceData[i];
              const g = faceData[i + 1];
              const b = faceData[i + 2];
              const cb = 128 - 0.168736 * r - 0.331264 * g + 0.5 * b;
              const cr = 128 + 0.5 * r - 0.418688 * g - 0.081312 * b;
              if (cb >= 77 && cb <= 130 && cr >= 130 && cr <= 175) {
                skinPixels++;
              }
              sampledFace++;
            }
            if (sampledFace > 0 && (skinPixels / sampledFace) >= 0.14) {
              isFaceFound = true;
            }
          }

          // 2. Deteksi Kartu KTP (Area Kanan Layar Pengguna: x: 165..305, y: 45..195)
          let isCardFound = false;
          const cardW = 135;
          const cardH = 135;
          const cardImg = analyzeCtx.getImageData(168, 50, cardW, cardH);
          const cardData = cardImg.data;
          let cardSkinCount = 0;
          let cardEdges = 0;
          let cardLumSum = 0;
          let cardSampled = 0;

          for (let y = 2; y < cardH - 2; y += 2) {
            for (let x = 2; x < cardW - 2; x += 2) {
              const idx = (y * cardW + x) * 4;
              const r = cardData[idx];
              const g = cardData[idx + 1];
              const b = cardData[idx + 2];
              const lum = 0.299 * r + 0.587 * g + 0.114 * b;
              cardLumSum += lum;
              cardSampled++;

              const cb = 128 - 0.168736 * r - 0.331264 * g + 0.5 * b;
              const cr = 128 + 0.5 * r - 0.418688 * g - 0.081312 * b;
              if (cb >= 77 && cb <= 130 && cr >= 130 && cr <= 175) {
                cardSkinCount++;
              }

              const idxR = (y * cardW + (x + 2)) * 4;
              const lumR = 0.299 * cardData[idxR] + 0.587 * cardData[idxR + 1] + 0.114 * cardData[idxR + 2];
              const idxD = ((y + 2) * cardW + x) * 4;
              const lumD = 0.299 * cardData[idxD] + 0.587 * cardData[idxD + 1] + 0.114 * cardData[idxD + 2];

              const diff = Math.abs(lum - lumR) + Math.abs(lum - lumD);
              if (diff > 25) {
                cardEdges++;
              }
            }
          }

          const cardSkinRatio = cardSampled > 0 ? cardSkinCount / cardSampled : 0;
          const cardEdgeRatio = cardSampled > 0 ? cardEdges / cardSampled : 0;
          const cardAvgLum = cardSampled > 0 ? cardLumSum / cardSampled : 0;

          // KTP memiliki kontras teks/tepi tinggi, bukan didominasi kulit wajah (skin < 45%)
          if (cardEdgeRatio >= 0.075 && cardAvgLum >= 35 && cardAvgLum <= 245 && cardSkinRatio < 0.45) {
            isCardFound = true;
          }

          faceDetected = isFaceFound;
          cardDetected = isCardFound;

          // Update HUD & Overlay Classes
          if (hudFace && hudFaceText) {
            hudFace.classList.toggle("is-detected", faceDetected);
            hudFaceText.textContent = faceDetected ? "✓ Wajah Pas" : "Wajah: Arahkan ke kiri";
          }
          if (frameFace && labelFace) {
            frameFace.classList.toggle("is-detected", faceDetected);
            labelFace.textContent = faceDetected ? "✓ Wajah Pas" : "Wajah";
          }

          if (hudCard && hudCardText) {
            hudCard.classList.toggle("is-detected", cardDetected);
            hudCardText.textContent = cardDetected ? "✓ KTP Pas" : "KTP: Dekatkan ke kanan";
          }
          if (frameCard && labelCard) {
            frameCard.classList.toggle("is-detected", cardDetected);
            labelCard.textContent = cardDetected ? "✓ KTP Pas" : "KTP";
          }

          // Auto-capture saat keduanya terdeteksi
          if (faceDetected && cardDetected) {
            steadyDetectionFrames++;
            if (captureButton) {
              captureButton.disabled = false;
              captureButton.classList.add("is-ready");
              captureButton.innerHTML = "📸 Ambil Foto";
            }

            const remaining = Math.max(1, REQUIRED_STEADY_FRAMES - steadyDetectionFrames + 1);
            if (countdownEl && countdownNumberEl) {
              countdownNumberEl.textContent = String(remaining);
              countdownEl.style.display = "block";
            }

            if (status) {
              status.textContent = `📸 Wajah & KTP terdeteksi! Tahan posisi... (${remaining})`;
            }

            if (steadyDetectionFrames >= REQUIRED_STEADY_FRAMES) {
              if (countdownEl) countdownEl.style.display = "none";
              takePhoto();
              return;
            }
          } else {
            steadyDetectionFrames = 0;
            if (countdownEl) {
              countdownEl.style.display = "none";
            }
            if (captureButton) {
              captureButton.disabled = true;
              captureButton.classList.remove("is-ready");
              captureButton.innerHTML = "📷 Arahkan Wajah &amp; KTP";
            }

            if (status) {
              if (faceDetected && !cardDetected) {
                status.textContent = "Wajah sudah terdeteksi di kiri. Silakan posisikan kartu KTP di kotak kanan.";
              } else if (!faceDetected && cardDetected) {
                status.textContent = "Kartu KTP terdeteksi di kanan. Silakan posisikan wajah Anda di lingkaran kiri.";
              } else {
                status.textContent = "Pegang fisik KTP di samping wajah (kiri: Wajah, kanan: KTP). Foto akan diambil otomatis.";
              }
            }
          }
        } catch (_) {}
      }

      function startDetectionLoop() {
        stopDetectionLoop();
        detectionTimer = window.setInterval(runRealtimeDetection, 280);
      }

      function stopDetectionLoop() {
        if (detectionTimer) {
          window.clearInterval(detectionTimer);
          detectionTimer = null;
        }
      }

      if (video && canvas && form && actionInput && status) {
        async function startCamera() {
          if (!navigator.mediaDevices?.getUserMedia) {
            status.textContent =
              "Browser ini tidak mendukung kamera. Silakan pilih verifikasi manual.";
            return;
          }
          if (startButton) {
            startButton.disabled = true;
            startButton.textContent = "Membuka Kamera...";
          }
          status.textContent = "Menghubungkan ke kamera Anda...";
          if (error) error.hidden = true;

          try {
            stream = await navigator.mediaDevices.getUserMedia({
              video: {
                facingMode: "user",
                width: { ideal: 1280 },
                height: { ideal: 720 },
              },
              audio: false,
            });
            video.srcObject = stream;
            video.hidden = false;
            video.style.display = "block";
            if (placeholder) {
              placeholder.hidden = true;
              placeholder.style.display = "none";
            }
            if (overlay) {
              overlay.hidden = false;
              overlay.style.display = "flex";
            }
            if (hud) {
              hud.style.display = "flex";
            }
            if (previewImg) {
              previewImg.hidden = true;
              previewImg.style.display = "none";
              previewImg.classList.remove("is-shown");
              previewImg.src = "";
            }
            if (previewBadge) {
              previewBadge.style.display = "none";
            }
            if (startButton) startButton.style.display = "none";
            if (captureButton) {
              captureButton.style.display = "block";
              captureButton.disabled = true;
              captureButton.classList.remove("is-ready");
              captureButton.innerHTML = "📷 Arahkan Wajah &amp; KTP";
            }
            if (confirmGroup) confirmGroup.style.display = "none";

            isCapturing = false;
            steadyDetectionFrames = 0;
            startDetectionLoop();
          } catch (cameraError) {
            if (startButton) {
              startButton.disabled = false;
              startButton.innerHTML = "&#128247; Buka Kamera";
            }
            const msg =
              cameraError?.name === "NotAllowedError"
                ? "Izin kamera ditolak. Silakan izinkan akses kamera di browser Anda."
                : cameraError?.name === "NotReadableError"
                  ? "Kamera sedang digunakan aplikasi lain. Tutup Zoom/aplikasi lain lalu coba lagi."
                  : "Kamera tidak dapat dibuka. Anda dapat menggunakan opsi verifikasi manual.";
            status.textContent = msg;
            if (error) {
              error.textContent = msg;
              error.hidden = false;
            }
          }
        }

        function retakePhoto() {
          stopDetectionLoop();
          isCapturing = false;
          steadyDetectionFrames = 0;
          capturedBlob = null;
          if (countdownEl) countdownEl.style.display = "none";
          if (previewImg) {
            previewImg.hidden = true;
            previewImg.style.display = "none";
            previewImg.classList.remove("is-shown");
            previewImg.src = "";
          }
          if (previewBadge) {
            previewBadge.style.display = "none";
          }
          if (confirmGroup) confirmGroup.style.display = "none";
          if (captureButton) {
            captureButton.style.display = "block";
            captureButton.disabled = true;
            captureButton.classList.remove("is-ready");
            captureButton.innerHTML = "📷 Arahkan Wajah &amp; KTP";
          }
          if (overlay) {
            overlay.hidden = false;
            overlay.style.display = "flex";
          }
          if (hud) {
            hud.style.display = "flex";
          }
          if (video) {
            video.hidden = false;
            video.style.display = "block";
          }
          if (error) error.hidden = true;

          faceDetected = false;
          cardDetected = false;
          if (hudFace) hudFace.classList.remove("is-detected");
          if (frameFace) frameFace.classList.remove("is-detected");
          if (hudCard) hudCard.classList.remove("is-detected");
          if (frameCard) frameCard.classList.remove("is-detected");

          if (!stream || !stream.active) {
            startCamera();
          } else {
            startDetectionLoop();
          }
        }

        function proceedToSubtest(redirectUrl = "") {
          stopDetectionLoop();
          const nextUrl =
            redirectUrl ||
            confirmSubmitButton?.dataset?.nextUrl ||
            identityCapture.dataset.nextUrl;

          status.textContent = "Membuka soal tes...";
          stream?.getTracks().forEach((track) => track.stop());
          if (nextUrl) {
            window.location.href = nextUrl;
          }
        }

        async function uploadIdentityPhoto(image) {
          stopDetectionLoop();
          status.textContent = "Menyimpan foto identitas...";
          if (confirmSubmitButton) confirmSubmitButton.disabled = true;
          if (retakeButton) retakeButton.disabled = true;

          try {
            actionInput.value = "capture";
            const body = new FormData(form);
            body.set("snapshot", image, "capture.jpg");
            const actionUrl =
              form.getAttribute("action") ||
              (typeof form.action === "string" && !form.action.includes("[object")
                ? form.action
                : "");
            if (!actionUrl) {
              throw new Error("Alamat penyimpanan foto tidak tersedia. Muat ulang halaman lalu coba kembali.");
            }

            const response = await fetch(actionUrl, {
              method: "POST",
              body,
              credentials: "same-origin",
              headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
              },
            });
            let result;
            try {
              result = await response.json();
            } catch {
              throw new Error("Respons penyimpanan foto tidak valid. Silakan coba kembali.");
            }
            if (
              !response.ok ||
              !result?.success ||
              typeof result?.data?.redirect !== "string"
            ) {
              throw new Error(
                result?.data?.message ||
                  "Foto identitas gagal disimpan. Periksa koneksi lalu coba kembali.",
              );
            }

            proceedToSubtest(result.data.redirect);
          } catch (uploadError) {
            const message =
              uploadError instanceof Error
                ? uploadError.message
                : "Foto identitas gagal disimpan. Periksa koneksi lalu coba kembali.";
            status.textContent = message;
            if (error) {
              error.textContent = message;
              error.hidden = false;
            }
            if (confirmSubmitButton) confirmSubmitButton.disabled = false;
            if (retakeButton) retakeButton.disabled = false;
          }
        }

        if (startButton) {
          startButton.addEventListener("click", startCamera);
        }

        if (captureButton) {
          captureButton.addEventListener("click", takePhoto);
        }

        if (retakeButton) {
          retakeButton.addEventListener("click", retakePhoto);
        }

        if (confirmSubmitButton) {
          confirmSubmitButton.addEventListener("click", function submitCaptured() {
            if (capturedBlob) {
              uploadIdentityPhoto(capturedBlob);
            } else {
              const message =
                "Ambil foto identitas terlebih dahulu sebelum melanjutkan.";
              status.textContent = message;
              if (error) {
                error.textContent = message;
                error.hidden = false;
              }
            }
          });
        }

        if (manualButton) {
          manualButton.addEventListener("click", function requestManual() {
            actionInput.value = "manual";
          });
        }

        if (navigator.mediaDevices?.getUserMedia && window.isSecureContext) {
          setTimeout(function autoStart() {
            if (video.hidden && !capturedBlob) {
              startCamera();
            }
          }, 350);
        }

        window.addEventListener("pagehide", function stopIdentityCamera() {
          stopDetectionLoop();
          stream?.getTracks().forEach((track) => track.stop());
        });
      }
    }

    const tabWatch = document.querySelector("[data-psychotest-tab-watch]");
    if (tabWatch) {
      const ajaxUrl = tabWatch.dataset.ajaxUrl;
      const nonce = tabWatch.dataset.nonce;
      const applicationId = tabWatch.dataset.applicationId;
      const status = tabWatch.querySelector("[data-tab-watch-status]");
      let inactiveSince = null;
      document.addEventListener("visibilitychange", function recordTabSwitch() {
        const eventToken = window.crypto?.randomUUID?.();
        if (!eventToken) {
          if (status) {
            status.textContent = "Browser tidak menyediakan token aman. Peristiwa belum dikirim.";
          }
          return;
        }
        const returning = !document.hidden;
        const durationMs = returning && null !== inactiveSince
          ? Math.round(performance.now() - inactiveSince)
          : 0;
        inactiveSince = document.hidden ? performance.now() : null;
        const body = new URLSearchParams({
          action: "recruitment_proctoring_event",
          nonce: nonce || "",
          event_type: document.hidden ? "TAB_HIDDEN" : "TAB_VISIBLE",
          event_token: eventToken,
          detection_duration_ms: String(durationMs),
        });
        if (applicationId) {
          body.set("application_id", applicationId);
        }
        fetch(ajaxUrl || "", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString(),
          keepalive: true,
        })
          .then(async function verifyTabEvent(response) {
            const result = await response.json();
            if (!response.ok || !result?.success) {
              throw new Error("Perpindahan tab belum berhasil dicatat.");
            }
          })
          .catch(function reportTabEventFailure() {
            if (status) {
              status.textContent =
                "Perpindahan tab belum berhasil dicatat. Kamera belum terhubung; integrasi disiapkan oleh PIC.";
            }
          });
      });
    }

    const watch = document.querySelector("[data-psychotest-proctoring-watch]");
    if (!watch) {
      return;
    }
    const video = watch.querySelector("[data-proctoring-watch-video]");
    const status = watch.querySelector("[data-proctoring-watch-status]");
    const faceStatus = watch.querySelector("[data-proctoring-face-status]");
    const warning = watch.querySelector("[data-proctoring-watch-warning]");
    const restartCameraButton = watch.querySelector("[data-proctoring-restart-camera]");
    const ajaxUrl = watch.dataset.ajaxUrl;
    const nonce = watch.dataset.nonce;
    const applicationId = watch.dataset.applicationId;
    const cameraMode = watch.dataset.cameraMode;
    if (!video || !status || !ajaxUrl || !nonce) {
      return;
    }
    let pointerStart = null;
    const setWatchPosition = function setWatchPosition(left, top) {
      const bounds = watch.getBoundingClientRect();
      const maxLeft = Math.max(12, window.innerWidth - bounds.width - 12);
      const maxTop = Math.max(12, window.innerHeight - bounds.height - 12);
      const safeLeft = Math.max(12, Math.min(left, maxLeft));
      const safeTop = Math.max(12, Math.min(top, maxTop));
      watch.style.left = `${safeLeft}px`;
      watch.style.top = `${safeTop}px`;
      watch.style.right = "auto";
      watch.style.bottom = "auto";
      try {
        sessionStorage.setItem("daw_proctoring_watch_pos", JSON.stringify({ left: safeLeft, top: safeTop }));
      } catch (_) {}
    };

    try {
      const savedPos = JSON.parse(sessionStorage.getItem("daw_proctoring_watch_pos") || "null");
      if (savedPos && Number.isFinite(savedPos.left) && Number.isFinite(savedPos.top)) {
        setWatchPosition(savedPos.left, savedPos.top);
      }
    } catch (_) {}
    watch.addEventListener("pointerdown", function startWatchDrag(event) {
      if (!event.isPrimary || ("mouse" === event.pointerType && 0 !== event.button)) {
        return;
      }
    if (event.target.closest("button, a, input, select, textarea")) {
      return;
    }
      const bounds = watch.getBoundingClientRect();
      if (event.clientX >= bounds.right - 20 && event.clientY >= bounds.bottom - 20) {
        return;
      }
      event.preventDefault();
      pointerStart = {
        pointerId: event.pointerId,
        x: event.clientX,
        y: event.clientY,
        left: bounds.left,
        top: bounds.top,
      };
      watch.style.left = `${bounds.left}px`;
      watch.style.top = `${bounds.top}px`;
      watch.style.right = "auto";
      watch.style.bottom = "auto";
      watch.classList.add("is-moving");
      if (typeof watch.setPointerCapture === "function") {
        watch.setPointerCapture(event.pointerId);
      }
    });
    watch.addEventListener("pointermove", function moveWatch(event) {
      if (!pointerStart || pointerStart.pointerId !== event.pointerId) {
        return;
      }
      setWatchPosition(
        pointerStart.left + event.clientX - pointerStart.x,
        pointerStart.top + event.clientY - pointerStart.y,
      );
    });
    const stopWatchDrag = function stopWatchDrag(event) {
      if (!pointerStart || pointerStart.pointerId !== event.pointerId) {
        return;
      }
      pointerStart = null;
      watch.classList.remove("is-moving");
    };
    watch.addEventListener("pointerup", stopWatchDrag);
    watch.addEventListener("pointercancel", stopWatchDrag);
    watch.addEventListener("lostpointercapture", stopWatchDrag);
    watch.addEventListener("keydown", function moveWatchWithKeyboard(event) {
      const step = event.shiftKey ? 32 : 12;
      const movement = {
        ArrowDown: [0, step],
        ArrowLeft: [-step, 0],
        ArrowRight: [step, 0],
        ArrowUp: [0, -step],
      }[event.key];
      if (!movement) {
        return;
      }
      event.preventDefault();
      const bounds = watch.getBoundingClientRect();
      setWatchPosition(bounds.left + movement[0], bounds.top + movement[1]);
    });
    window.addEventListener("resize", function keepWatchInViewport() {
      if (!watch.style.left || !watch.style.top) {
        return;
      }
      const bounds = watch.getBoundingClientRect();
      setWatchPosition(bounds.left, bounds.top);
    });
    let stream = null;
    let stopFaceMonitor = null;

    let warningTimer = null;
    const showWarning = function showWarning(resultData) {
      if (!warning || !resultData?.warning_message) {
        return;
      }
      warning.classList.remove("is-repeated", "is-serious");
      if (["repeated", "serious"].includes(resultData.warning_level)) {
        warning.classList.add(`is-${resultData.warning_level}`);
      }
      warning.textContent = resultData.warning_message;
      warning.hidden = false;
      window.clearTimeout(warningTimer);
      warningTimer = window.setTimeout(function hideWarning() {
        warning.hidden = true;
      }, 10000);
    };

    const sendEvent = async function sendEvent(eventType, withSnapshot, details = {}) {
      if (!window.crypto?.randomUUID) {
        status.textContent = "Browser tidak menyediakan token aman. Peristiwa belum dikirim.";
        return false;
      }
      const body = new FormData();
      body.set("action", "recruitment_proctoring_event");
      body.set("nonce", nonce);
      body.set("event_type", eventType);
      body.set("event_token", details.eventToken || window.crypto.randomUUID());
      if (Number.isFinite(details.durationMs)) {
        body.set("detection_duration_ms", String(Math.round(details.durationMs)));
      }
      if (Number.isFinite(details.confidence)) {
        body.set("detection_confidence", String(details.confidence));
      }
      if (applicationId) {
        body.set("application_id", applicationId);
      }
      if (withSnapshot && stream && video.videoWidth && video.videoHeight) {
        const canvas = document.createElement("canvas");
        const scale = Math.min(1, 480 / video.videoWidth);
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        canvas.getContext("2d").drawImage(video, 0, 0, canvas.width, canvas.height);
        let image = await new Promise((resolve) =>
          canvas.toBlob(resolve, "image/jpeg", 0.45),
        );
        if (image && 48_000 < image.size) {
          canvas.width = Math.round(video.videoWidth * Math.min(1, 320 / video.videoWidth));
          canvas.height = Math.round(video.videoHeight * Math.min(1, 320 / video.videoWidth));
          canvas.getContext("2d").drawImage(video, 0, 0, canvas.width, canvas.height);
          image = await new Promise((resolve) =>
            canvas.toBlob(resolve, "image/jpeg", 0.35),
          );
        }
        if (image) {
          body.set("snapshot", image, "alert.jpg");
        }
      }
      for (let attempt = 0; attempt < 2; attempt += 1) {
        try {
          const response = await fetch(ajaxUrl, {
            method: "POST",
            body,
            credentials: "same-origin",
            keepalive: true,
          });
          if (!response.ok) {
            throw new Error("Proctoring event was not accepted.");
          }
          const result = await response.json();
          if (!result?.success) {
            throw new Error("Proctoring event was not saved.");
          }
          showWarning(result.data);
          status.textContent = result.data?.captured
            ? "Event terkonfirmasi dan snapshot tersimpan untuk ditinjau HR."
            : "Event tercatat untuk ditinjau HR; hasil deteksi bukan keputusan kecurangan.";
          return true;
        } catch {
          if (1 === attempt) {
            status.textContent = "Peringatan belum terkonfirmasi. Periksa koneksi internet.";
          }
        }
      }
      return false;
    };

    let tabInactiveSince = null;
    document.addEventListener("visibilitychange", function recordTabChange() {
      const returning = !document.hidden;
      const durationMs = returning && null !== tabInactiveSince
        ? performance.now() - tabInactiveSince
        : 0;
      tabInactiveSince = document.hidden ? performance.now() : null;
      void sendEvent(
        document.hidden ? "TAB_HIDDEN" : "TAB_VISIBLE",
        document.hidden && "manual" !== cameraMode,
        { durationMs },
      );
    });
    if ("manual" === cameraMode) {
      return;
    }
    let violationConfig = {};
    try {
      violationConfig = JSON.parse(watch.dataset.violationConfig || "{}");
    } catch {
      status.textContent = "Konfigurasi threshold kamera tidak valid; deteksi tidak dimulai.";
      if (faceStatus) {
        faceStatus.textContent = "Hubungi HR agar konfigurasi pemantauan diperiksa.";
      }
      return;
    }

    const startFaceMonitor = async function startFaceMonitor() {
      if (!faceStatus || stopFaceMonitor) {
        return;
      }
      try {
        const { startPsychotestFaceMonitor } = await import(
          "./psychotest-face-monitor.js"
        );
        stopFaceMonitor = await startPsychotestFaceMonitor({
          video,
          runtimeUrl: watch.dataset.faceRuntimeUrl,
          assetsRoot: watch.dataset.faceAssetsRoot,
          violationConfig,
          onStatus: (message) => {
            faceStatus.textContent = message;
          },
          onAlert: (eventType, details) => sendEvent(eventType, true, details),
          onError: async () => {
            faceStatus.textContent =
              "Deteksi wajah gagal berjalan. Status dicatat untuk tinjauan HR.";
            if (false === (await sendEvent("FACE_DETECTION_UNAVAILABLE", false))) {
              faceStatus.textContent =
                "Deteksi wajah gagal dan statusnya belum berhasil dicatat. Periksa koneksi.";
            }
          },
        });
      } catch {
        faceStatus.textContent =
          "Model deteksi wajah tidak dapat dimuat. Status dicatat untuk tinjauan HR.";
        if (false === (await sendEvent("FACE_DETECTION_UNAVAILABLE", false))) {
          faceStatus.textContent =
            "Model deteksi wajah gagal dimuat dan statusnya belum berhasil dicatat.";
        }
      }
    };

    const attachCamera = async function attachCamera(mediaStream) {
      const previousStream = stream;
      stream = mediaStream;
      video.srcObject = mediaStream;
      status.textContent = "Kamera aktif. Tidak ada audio yang direkam.";
      if (restartCameraButton) {
        restartCameraButton.hidden = true;
      }
      for (const track of mediaStream.getVideoTracks()) {
        track.addEventListener("ended", function reportEndedCamera() {
          if (stream !== mediaStream) {
            return;
          }
          status.textContent = "Kamera terputus; sistem menunggu threshold sebelum mencatat event.";
          if (restartCameraButton) {
            restartCameraButton.hidden = false;
          }
        });
      }
      if (previousStream && previousStream !== mediaStream) {
        previousStream.getTracks().forEach((track) => track.stop());
      }
      await startFaceMonitor();
    };

    const activateCamera = async function activateCamera() {
      if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        status.textContent = "Kamera memerlukan HTTPS atau browser yang mendukung kamera.";
        if (faceStatus) {
          faceStatus.textContent = "Deteksi wajah tidak tersedia pada perangkat ini.";
        }
        await sendEvent("CAMERA_UNAVAILABLE", false);
        return;
      }
      if (restartCameraButton) {
        restartCameraButton.disabled = true;
      }
      try {
        const mediaStream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: "user", width: { ideal: 640 }, height: { ideal: 480 } },
          audio: false,
        });
        await attachCamera(mediaStream);
      } catch {
        status.textContent = "Kamera tidak tersedia. Coba aktifkan kembali atau minta verifikasi manual HR.";
        if (faceStatus) {
          faceStatus.textContent = "Deteksi wajah menunggu kamera aktif.";
        }
        if (restartCameraButton) {
          restartCameraButton.hidden = false;
        }
        await sendEvent("CAMERA_UNAVAILABLE", false);
      } finally {
        if (restartCameraButton) {
          restartCameraButton.disabled = false;
        }
      }
    };

    restartCameraButton?.addEventListener("click", function restartCamera() {
      void activateCamera();
    });
    void activateCamera();
    window.addEventListener("pagehide", function stopAssessmentCamera() {
      stopFaceMonitor?.();
      stream?.getTracks().forEach((track) => track.stop());
    });
  }

  function setupPsychotestDeviceCheck() {
    const deviceCheck = document.querySelector(
      "[data-psychotest-device-check]",
    );
    if (!deviceCheck) {
      return;
    }

    const cameraStatus = document.querySelector("[data-device-camera-status]");
    const browserStatus = document.querySelector(
      "[data-device-browser-status]",
    );
    const connectionStatus = document.querySelector(
      "[data-device-connection-status]",
    );
    const permissionButton = document.querySelector("[data-device-permission]");
    const retryButton = document.querySelector("[data-device-retry]");
    const continueButton = document.querySelector("[data-device-continue]");
    const videoElement = document.querySelector("[data-device-video]");
    const cameraShell = document.querySelector("[data-device-camera-shell]");
    const emptyState = document.querySelector("[data-device-empty]");
    const unsupportedBanner = document.querySelector(
      "[data-device-browser-banner]",
    );
    if (
      !cameraStatus ||
      !browserStatus ||
      !connectionStatus ||
      !permissionButton ||
      !retryButton ||
      !continueButton ||
      !videoElement ||
      !cameraShell ||
      !emptyState ||
      !unsupportedBanner
    ) {
      return;
    }

    const cameraRequired = "1" === deviceCheck.dataset.cameraRequired;
    let stream = null;
    let cameraReady = false;
    let networkReady = Boolean(navigator.onLine);

    const updateStatus = function updateStatus(
      statusNode,
      state,
      title,
      message,
    ) {
      statusNode.classList.remove("is-success", "is-warning", "is-error");
      statusNode.classList.add(
        state === "success"
          ? "is-success"
          : state === "error"
            ? "is-error"
            : "is-warning",
      );
      const icon = statusNode.querySelector("[data-device-status-icon]");
      const titleNode = statusNode.querySelector("[data-device-status-title]");
      const copyNode = statusNode.querySelector("[data-device-status-copy]");

      if (icon) {
        icon.textContent =
          state === "success" ? "✓" : state === "error" ? "!" : "•";
      }
      if (titleNode) {
        titleNode.textContent = title;
      }
      if (copyNode) {
        copyNode.textContent = message;
      }
    };

    const setContinueState = function setContinueState() {
      const canContinue = networkReady && (!cameraRequired || cameraReady);
      continueButton.disabled = !canContinue;
      continueButton.setAttribute("aria-disabled", String(!canContinue));
    };

    const stopStream = function stopStream() {
      if (!stream) {
        return;
      }

      stream.getTracks().forEach(function stopTrack(track) {
        track.stop();
      });
      stream = null;
      cameraReady = false;
      videoElement.srcObject = null;
      videoElement.pause();
      videoElement.hidden = true;
      cameraShell.classList.add("is-empty");
      emptyState.hidden = false;
      permissionButton.disabled = false;
      permissionButton.textContent = "Izinkan Kamera";
    };

    const handleUnsupportedBrowser = function handleUnsupportedBrowser() {
      unsupportedBanner.hidden = !cameraRequired;
      updateStatus(
        browserStatus,
        cameraRequired ? "error" : "warning",
        cameraRequired ? "Browser tidak mendukung" : "Kamera opsional tidak tersedia",
        cameraRequired
          ? "Gunakan browser modern seperti Chrome atau Edge untuk menjalankan tes."
          : "Tes ini dapat dilanjutkan tanpa akses kamera.",
      );
      updateStatus(
        cameraStatus,
        cameraRequired ? "error" : "warning",
        cameraRequired ? "Kamera tidak tersedia" : "Kamera opsional tidak tersedia",
        cameraRequired
          ? "Browser ini tidak mendukung akses kamera."
          : "Tes dapat dilanjutkan tanpa kamera karena pengaturan tes tidak mewajibkannya.",
      );
      permissionButton.disabled = true;
      permissionButton.textContent = "Browser Tidak Didukung";
      setContinueState();
    };

    const setNetworkStatus = function setNetworkStatus() {
      if (navigator.onLine) {
        networkReady = true;
        updateStatus(
          connectionStatus,
          "success",
          "Koneksi internet siap",
          "Koneksi internet terdeteksi dan stabil untuk melanjutkan tes.",
        );
        setContinueState();
        return;
      }

      networkReady = false;
      updateStatus(
        connectionStatus,
        "warning",
        "Jaringan tidak stabil",
        "Periksa koneksi internet Anda sebelum melanjutkan tes.",
      );
      setContinueState();
    };

    const setBrowserStatus = function setBrowserStatus() {
      if (!window.isSecureContext) {
        if (window.location.protocol === "http:" && window.location.hostname !== "localhost") {
          window.location.protocol = "https:";
          return;
        }
        unsupportedBanner.hidden = false;
        unsupportedBanner.textContent = "HTTPS diperlukan untuk mengakses kamera";
        updateStatus(
          browserStatus,
          "error",
          "Akses HTTPS diperlukan",
          "Browser memblokir kamera pada HTTP. Buka situs melalui HTTPS atau localhost.",
        );
        updateStatus(
          cameraStatus,
          cameraRequired ? "error" : "warning",
          cameraRequired ? "Kamera memerlukan HTTPS" : "Kamera opsional tidak tersedia",
          cameraRequired
            ? "Gunakan HTTPS atau localhost agar izin kamera dapat diminta."
            : "Tes dapat dilanjutkan tanpa kamera karena pengaturan tes tidak mewajibkannya.",
        );
        permissionButton.disabled = false;
        permissionButton.textContent = "Beralih ke HTTPS";
        permissionButton.onclick = function () {
          window.location.protocol = "https:";
        };
        setContinueState();
        return;
      }

      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        handleUnsupportedBrowser();
        return;
      }

      unsupportedBanner.hidden = true;
      updateStatus(
        browserStatus,
        "success",
        "Browser siap",
        "Browser mendukung pengecekan kamera.",
      );
    };

    const handleRequestSuccess = function handleRequestSuccess(mediaStream) {
      stream = mediaStream;
      videoElement.srcObject = mediaStream;
      videoElement.hidden = false;
      cameraReady = true;
      cameraShell.classList.remove("is-empty");
      emptyState.hidden = true;
      updateStatus(
        cameraStatus,
        "success",
        "Kamera aktif",
        "Izin akses kamera telah diberikan.",
      );
      permissionButton.disabled = true;
      permissionButton.textContent = "Kamera Sudah Aktif";
      mediaStream.getVideoTracks().forEach(function watchCameraTrack(track) {
        track.addEventListener("ended", function handleCameraTrackEnded() {
          if (stream !== mediaStream) {
            return;
          }
          stopStream();
          updateStatus(
            cameraStatus,
            "error",
            "Kamera terputus",
            "Hubungkan kembali kamera lalu tekan “Izinkan Kamera”.",
          );
          permissionButton.disabled = false;
          permissionButton.textContent = "Izinkan Kamera";
          setContinueState();
        });
      });
      setContinueState();
    };

    const handleRequestError = function handleRequestError(error) {
      const name = error && error.name ? error.name : "UnknownError";
      let title = "Kamera belum aktif";
      let message = "Klik “Izinkan Kamera” untuk memulai pengecekan.";

      if ("NotAllowedError" === name) {
        title = "Izin dibatalkan";
        message = "Akses kamera dibatalkan. Silakan izinkan kembali.";
      } else if ("NotFoundError" === name) {
        title = "Kamera tidak ditemukan";
        message = "Hubungkan perangkat kamera lalu coba lagi.";
      } else if ("NotReadableError" === name) {
        title = "Kamera sedang dipakai";
        message =
          "Kamera sedang digunakan oleh perangkat lain. Tutup aplikasi lain dan coba lagi.";
      } else if ("SecurityError" === name) {
        title = "Akses dibatasi";
        message =
          "Halaman ini harus diakses melalui HTTPS atau localhost agar kamera dapat dipakai.";
      }

      updateStatus(cameraStatus, "error", title, message);
      permissionButton.disabled = false;
      permissionButton.textContent = "Izinkan Kamera";
      setContinueState();
    };

    setBrowserStatus();
    setNetworkStatus();
    setContinueState();
    window.addEventListener("online", setNetworkStatus);
    window.addEventListener("offline", setNetworkStatus);

    permissionButton.addEventListener("click", function requestCameraAccess() {
      if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        if (!window.isSecureContext && window.location.protocol === "http:") {
          window.location.protocol = "https:";
          return;
        }
        setBrowserStatus();
        return;
      }

      if (stream) {
        stopStream();
      }

      permissionButton.disabled = true;
      permissionButton.textContent = "Meminta akses...";

      navigator.mediaDevices
        .getUserMedia({
          video: {
            facingMode: "user",
            width: { ideal: 1280 },
            height: { ideal: 720 },
          },
          audio: false,
        })
        .then(handleRequestSuccess)
        .catch(handleRequestError)
        .finally(function resetButtonState() {
          if (!stream) {
            permissionButton.disabled = false;
            permissionButton.textContent = "Izinkan Kamera";
          }
        });
    });

    retryButton.addEventListener("click", function retryCameraCheck() {
      stopStream();
      unsupportedBanner.hidden = true;
      setBrowserStatus();
      if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        setContinueState();
        return;
      }
      updateStatus(
        cameraStatus,
        "warning",
        "Kamera belum aktif",
        "Klik “Izinkan Kamera” untuk memulai pengecekan.",
      );
      permissionButton.disabled = false;
      permissionButton.textContent = "Izinkan Kamera";
      setContinueState();
    });

    continueButton.addEventListener("click", function continueToNextStep() {
      if (continueButton.disabled) {
        return;
      }
      const nextUrl = continueButton.dataset.nextUrl;
      if (nextUrl) {
        window.location.href = nextUrl;
      }
    });

    window.addEventListener("beforeunload", stopStream);
    document.addEventListener(
      "visibilitychange",
      function onPageVisibilityChanged() {
        if (document.hidden && stream) {
          stopStream();
          updateStatus(
            cameraStatus,
            "warning",
            "Kamera dijeda",
            "Kamera dihentikan saat halaman tidak aktif. Aktifkan kembali sebelum melanjutkan.",
          );
          setContinueState();
        }
      },
    );
  }
})();
