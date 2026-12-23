// public.js - Frontend JavaScript for the Recruitment Plugin public area.
(function recruitmentPublicScripts() {
  if (window.RecruitmentPublicScripts) {
    return;
  }
  window.RecruitmentPublicScripts = true;
  document.documentElement.classList.add("js");
  setupPortalRole();
  setupApplicantLoginPasswordToggle();
  setupApplicationWizard();
  setupApplicationHistoryControls();
  setupConsentButton();
  setupScreenExplorer();
  setupApplicantAccountMenu();
  setupAccountConfirmationRedirect();
  setupInterviewBookingReschedule();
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

  function setupApplicantLoginPasswordToggle() {
    document
      .querySelectorAll("[data-password-toggle]")
      .forEach(function setupPasswordToggle(button) {
        const input = document.getElementById(button.dataset.passwordToggle);
        if (!input) {
          return;
        }

        button.addEventListener("click", function togglePasswordVisibility() {
          const isVisible = "password" === input.type;
          input.type = isVisible ? "text" : "password";
          button.setAttribute(
            "aria-label",
            isVisible ? "Sembunyikan kata sandi" : "Tampilkan kata sandi",
          );
          button.setAttribute("aria-pressed", String(isVisible));
          button
            .querySelector(".daw-applicant-login__eye")
            .toggleAttribute("hidden", isVisible);
          button
            .querySelector(".daw-applicant-login__eye-off")
            .toggleAttribute("hidden", !isVisible);
        });

        button.hidden = false;
      });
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

  function setupInterviewBookingReschedule() {
    const form = document.querySelector("[data-interview-reschedule]");
    const toggleButton = document.querySelector("[data-reschedule-toggle]");
    const slotsPanel = document.querySelector("[data-reschedule-slots]");
    if (!toggleButton || !slotsPanel) {
      return;
    }

    const summary = slotsPanel.querySelector("[data-reschedule-summary]");
    const submitButton = slotsPanel.querySelector("[data-reschedule-submit]");
    const fallbackButton = form ? form.querySelector("[data-reschedule-fallback]") : null;
    if (slotsPanel.open) {
      slotsPanel.removeAttribute("open");
      slotsPanel.showModal();
    }
    toggleButton.setAttribute("aria-expanded", String(slotsPanel.open));

    toggleButton.addEventListener("click", function toggleInterviewReschedule() {
      if (slotsPanel.open) {
        slotsPanel.close();
      } else {
        slotsPanel.showModal();
        toggleButton.setAttribute("aria-expanded", "true");
      }
    });

    slotsPanel.addEventListener("cancel", function closeRescheduleDialogOnEscape(event) {
      event.preventDefault();
      slotsPanel.close();
    });
    slotsPanel.addEventListener("close", function updateRescheduleDialogState() {
      const isOpen = slotsPanel.open;
      toggleButton.setAttribute("aria-expanded", String(isOpen));
      if (!isOpen) {
        toggleButton.focus();
      }
    });
    slotsPanel.addEventListener("click", function closeRescheduleDialogOnBackdrop(event) {
      if (event.target === slotsPanel) {
        slotsPanel.close();
      }
    });

    if (!form || !summary || !submitButton) {
      return;
    }
    if (fallbackButton) {
      fallbackButton.hidden = true;
    }

    form.addEventListener("change", function updateRescheduleConfirmation(event) {
      const input = event.target.closest('input[name="schedule_id"]');
      if (!input || !input.checked) {
        return;
      }

      const slot = input.closest(".daw-interview-slot");
      const day = input.closest(".daw-interview-day");
      const time = slot ? slot.querySelector(".daw-interview-slot__details strong") : null;
      const details = slot ? slot.querySelector(".daw-interview-slot__details small") : null;
      const date = day ? day.querySelector("legend") : null;
      if (!slot || !day || !time || !details || !date) {
        return;
      }

      summary.textContent = `${date.textContent.trim()} · ${time.textContent.trim()} · ${details.textContent.trim()}`;
      submitButton.disabled = false;
    });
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
    const warning = root.querySelector("[data-iq-validation-warning]");
    const timers = [...document.querySelectorAll("[data-iq-timer]")];
    if (!form || !status || timers.length === 0) {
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
    const deadline = Number(root.dataset.deadline || 0);
    let deadlineReached = Math.floor(Date.now() / 1000) >= deadline;
    let deadlineSubmitAttempted = false;
    let submissionInProgress = false;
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
    const focusFirstUnansweredQuestion = function focusFirstUnansweredIqQuestion() {
      const firstUnansweredIndex = questions.findIndex(function findUnansweredQuestion(question) {
        return !savedQuestions.has(question.dataset.iqQuestion || "");
      });
      if (firstUnansweredIndex < 0) {
        if (warning) {
          warning.hidden = true;
        }
        return false;
      }
      if (warning) {
        warning.textContent = "Masih ada soal yang belum terjawab. Lengkapi semua soal sebelum melanjutkan.";
        warning.hidden = false;
      }
      showQuestion(firstUnansweredIndex);
      questions[firstUnansweredIndex]
        .querySelector("[data-iq-answer]:not(:disabled)")
        ?.focus();
      return true;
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
          if (deadlineReached) {
            return;
          }
          if (shouldAdvance && currentIndex === questionIndex) {
            if (questionIndex === questions.length - 1) {
              return;
            }
            showQuestion(questionIndex + 1);
          }
        })
        .catch(function keepSaveErrorVisible() {});
    });

    const submitIqAnswers = async function submitIqAssessment(formData) {
      try {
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
    };

    form.addEventListener("submit", function waitForIqSaves(event) {
      event.preventDefault();
      const timedOut = deadlineReached || Math.floor(Date.now() / 1000) >= deadline;
      if (!timedOut && focusFirstUnansweredQuestion()) {
        return;
      }
      if (submissionInProgress) {
        return;
      }
      submissionInProgress = true;
      deadlineReached = timedOut || deadlineReached;
      const formData = new FormData(form);
      form.inert = true;
      if (timedOut) {
        deadlineSubmitAttempted = true;
        if (warning && savedQuestions.size !== questions.length) {
          warning.textContent = "Waktu subtes habis. Jawaban kosong dihitung sebagai tidak dijawab.";
          warning.hidden = false;
        }
      } else if (warning) {
        warning.hidden = true;
      }
      if (finishButton) {
        finishButton.disabled = true;
        finishButton.textContent = "Memuat subtes berikutnya...";
      }
      status.textContent = timedOut ? "Waktu subtes habis. Menyelesaikan subtes..." : "Menyimpan jawaban subtes...";
      const pendingSaves = timedOut
        ? saveQueue.catch(function continueAfterExpiredSaveFailure() {})
        : saveQueue;
      pendingSaves
        .then(async function submitIqForm() {
          const expiredNow = timedOut || deadlineReached || Math.floor(Date.now() / 1000) >= deadline;
          if (!expiredNow && focusFirstUnansweredQuestion()) {
            submissionInProgress = false;
            form.inert = false;
            if (finishButton) {
              finishButton.disabled = false;
              finishButton.textContent = "Selesaikan subtes \u2192";
            }
            return;
          }
          if (expiredNow) {
            deadlineReached = true;
            deadlineSubmitAttempted = true;
          }
          await submitIqAnswers(formData);
        })
        .catch(function keepSubmitAvailableAfterSaveFailure() {
          submissionInProgress = false;
          form.inert = false;
          if (deadlineReached || Math.floor(Date.now() / 1000) >= deadline) {
            form.requestSubmit();
            return;
          }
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
    if (warning && !warning.hidden) {
      questions[currentIndex]?.querySelector("[data-iq-answer]:not(:disabled)")?.focus();
    }
    const updateTimer = function updateIqTimer() {
      if (!document.documentElement.contains(root)) {
        return;
      }
      const remaining = Math.max(0, deadline - Math.floor(Date.now() / 1000));
      const minutes = Math.floor(remaining / 60);
      const seconds = remaining % 60;
      const timeText = `${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;
      timers.forEach(function updateIqTimerDisplay(timer) {
        timer.textContent = timeText;
      });
      if (remaining === 0) {
        deadlineReached = true;
        if (!deadlineSubmitAttempted) {
          deadlineSubmitAttempted = true;
          form.requestSubmit();
        }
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
    if ("grid" === root.dataset.interface) {
      setupPauliGridAssessment(root);
      return;
    }
    setupPauliSequentialAssessment();
  }

  function setupPauliGridAssessment(root) {
    const status = root.querySelector("[data-pauli-save-status]");
    const grid = root.querySelector("[data-pauli-grid]");
    const viewport = root.querySelector("[data-pauli-grid-viewport]");
    const segmentTimer = root.querySelector("[data-pauli-segment-timer]");
    const totalTimer = root.querySelector("[data-pauli-total-timer]");
    const correctCount = root.querySelector("[data-pauli-correct]");
    const incorrectCount = root.querySelector("[data-pauli-incorrect]");
    const answeredCount = root.querySelector("[data-pauli-answered]");
    const segmentLabel = root.querySelector("[data-pauli-period-label]");
    const periodCount = root.querySelector("[data-pauli-period-count]");
    const answerWidth = Number(root.dataset.answerWidth || 3);
    const answerPlaceholder = "-".repeat(answerWidth);
    const maxAnswerValue = 1 === answerWidth ? 9 : 198;
    const pairsPerColumn = 100;
    const pairsPerBatch = 20 * pairsPerColumn;
    if (!status || !grid || !viewport || ![1, 3].includes(answerWidth)) {
      return;
    }

    let periods;
    try {
      periods = JSON.parse(root.dataset.periods || "[]");
    } catch (error) {
      status.textContent = "Data periode Pauli tidak dapat dibaca.";
      return;
    }
    if (!Array.isArray(periods) || !periods.length) {
      status.textContent = "Data soal Pauli tidak tersedia. Muat ulang halaman.";
      return;
    }

    periods = periods.map(function normalizeGridPeriod(period, index) {
      const numbers = Array.isArray(period.numbers) ? period.numbers.map(Number) : [];
      const answerText = String(period.answers || "");
      const answers = [];
      for (let answerIndex = 0; answerIndex < answerText.length; answerIndex += answerWidth) {
        answers.push(answerText.slice(answerIndex, answerIndex + answerWidth));
      }
      return {
        segment: Number(period.segment ?? index),
        deadline: Number(period.deadline || 0),
        numbers,
        answers,
        loaded: numbers.length > 1,
        version: 0,
        savedVersion: 0,
        queuedVersion: 0,
        saveTimer: 0,
        extending: false,
      };
    });

    let activeSegment = Number(root.dataset.segment || 0);
    const initialPeriod = periods[activeSegment];
    if (
      !initialPeriod ||
      !initialPeriod.loaded ||
      periods.some(function invalidGridPeriod(period, index) {
        if (!period.loaded) {
          return period.numbers.length !== 0 || period.answers.length !== 0;
        }
        return period.numbers.length - 1 !== period.answers.length ||
          period.numbers.some(function invalidNumber(number) {
            return !Number.isInteger(number) || number < 0 || number > 9;
          }) ||
          period.answers.some(function invalidAnswer(answer) {
            return answer !== answerPlaceholder && !/^[0-9]{1,3}$/.test(answer);
          }) ||
          (index < activeSegment && (function hasAnswerAfterGap() {
            let gap = false;
            return period.answers.some(function findGap(answer) {
              if (answer === answerPlaceholder) {
                gap = true;
                return false;
              }
              return gap;
            });
          })());
      })
    ) {
      status.textContent = "Data grid Pauli tidak sesuai. Muat ulang halaman atau hubungi tim HR.";
      return;
    }

    let visibleLimit = pairsPerBatch;
    let raguCells = new Set();
    let sessionFinished = false;
    let finishInProgress = false;
    let switchInProgress = false;
    let returnToActiveAfterCorrection = false;
    let rewindCursor = null;
    let saveQueue = Promise.resolve();
    let extensionPromise = Promise.resolve();
    let currentCells = [];
    let nextGlobalIndex = 0;
    let answeredScore = 0;
    let correctScore = 0;

    const countAnswered = function countGridAnswers(answers) {
      return answers.filter(function isAnswered(answer) {
        return answer !== answerPlaceholder;
      }).length;
    };
    const getLocalCursor = function getGridPeriodCursor(period) {
      const firstEmpty = period.answers.findIndex(function findFirstEmpty(answer) {
        return answer === answerPlaceholder;
      });
      return firstEmpty < 0 ? period.answers.length : firstEmpty;
    };
    const getCells = function getPauliGridCells() {
      const cells = [];
      periods.forEach(function appendPeriodCells(period, segment) {
        if (segment > activeSegment || !period.loaded) {
          return;
        }
        const pairCount = Math.max(0, period.numbers.length - 1);
        const visiblePairs = segment < activeSegment
          ? Math.min(pairCount, countAnswered(period.answers))
          : pairCount;
        for (let index = 0; index < visiblePairs; index += 1) {
          cells.push({
            segment,
            index,
            left: period.numbers[index],
            right: period.numbers[index + 1],
            answer: period.answers[index],
            answered: period.answers[index] !== answerPlaceholder,
          });
        }
      });
      return cells;
    };
    const keepGridInputVisible = function keepPauliGridInputVisible(input) {
      const inputBounds = input.getBoundingClientRect();
      const viewportBounds = viewport.getBoundingClientRect();
      const viewportTop = viewportBounds.top + viewport.clientTop + 8;
      const viewportBottom = viewportBounds.top + viewport.clientTop + viewport.clientHeight - 8;
      let scrollTop = viewport.scrollTop;
      let scrollLeft = viewport.scrollLeft;
      const preferredTop = viewportTop + viewport.clientHeight * 0.25;
      const lowerBoundary = viewportTop + viewport.clientHeight * 0.45;
      if (inputBounds.top < viewportTop || inputBounds.top > lowerBoundary) {
        scrollTop = Math.max(0, scrollTop + inputBounds.top - preferredTop);
      } else if (inputBounds.bottom > viewportBottom) {
        scrollTop += inputBounds.bottom - viewportBottom;
      }

      const activeColumn = input.closest("[data-pauli-grid-column]");
      if (activeColumn) {
        const columnLeft = activeColumn.offsetLeft;
        const columnRight = columnLeft + activeColumn.offsetWidth;
        if (columnLeft < scrollLeft + 8) {
          scrollLeft = Math.max(0, columnLeft - 8);
        } else if (columnRight > scrollLeft + viewport.clientWidth - 8) {
          scrollLeft = columnRight - viewport.clientWidth + 8;
        }
      }
      viewport.scrollTo({ top: scrollTop, left: scrollLeft, behavior: "auto" });
    };
    const updatePeriodLabels = function updateGridPeriodLabels() {
      if (segmentLabel) {
        segmentLabel.textContent =
          `TES PAULI · PERIODE REKAP ${activeSegment + 1} DARI ${periods.length}`;
      }
      if (periodCount) {
        periodCount.textContent = `${activeSegment + 1} / ${periods.length} periode`;
      }
    };
    const setGridInputsDisabled = function setGridInputsDisabled(disabled) {
      grid.querySelectorAll("[data-pauli-cell]").forEach(function setGridInputDisabled(input) {
        input.disabled = disabled;
        const cell = input.closest(".daw-pauli-grid__cell");
        if (cell) {
          cell.classList.toggle("is-locked", disabled);
        }
      });
    };
    const updateScoreboard = function updateGridScoreboard() {
      answeredScore = 0;
      correctScore = 0;
      periods.forEach(function countPeriodScore(period, segment) {
        if (segment > activeSegment || !period.loaded) {
          return;
        }
        const pairCount = Math.min(period.answers.length, Math.max(0, period.numbers.length - 1));
        for (let index = 0; index < pairCount; index += 1) {
          const answer = period.answers[index];
          if (answer === answerPlaceholder) {
            continue;
          }
          answeredScore += 1;
          const expected = period.numbers[index] + period.numbers[index + 1];
          const value = Number(answer);
          if (value === expected || value === expected % 10) {
            correctScore += 1;
          }
        }
      });
      displayScoreboard();
    };
    const displayScoreboard = function displayGridScoreboard() {
      if (correctCount) {
        correctCount.textContent = String(correctScore);
      }
      if (incorrectCount) {
        incorrectCount.textContent = String(answeredScore - correctScore);
      }
      if (answeredCount) {
        answeredCount.textContent = String(answeredScore);
      }
      root.dataset.correct = String(correctScore);
      root.dataset.incorrect = String(answeredScore - correctScore);
    };
    const updateActiveColumn = function updateGridActiveColumn() {
      grid.querySelectorAll(".daw-pauli-grid__column.is-active").forEach(function clearActiveColumn(column) {
        column.classList.remove("is-active");
      });
      const activeIndex = Math.min(nextGlobalIndex, Math.max(0, currentCells.length - 1));
      if (currentCells.length) {
        const activeColumn = grid.querySelector(
          `[data-pauli-grid-column="${Math.floor(activeIndex / pairsPerColumn)}"]`
        );
        if (activeColumn) {
          activeColumn.classList.add("is-active");
        }
      }
    };
    const focusNextCell = function focusNextGridCell() {
      const nextInput = grid.querySelector(`[data-pauli-cell="${nextGlobalIndex}"]`);
      if (nextInput && !nextInput.disabled) {
        nextInput.focus({ preventScroll: true });
        window.requestAnimationFrame(function revealNextGridInput() {
          if (
            grid.contains(nextInput) &&
            Number(nextInput.dataset.pauliCell) === nextGlobalIndex &&
            !nextInput.disabled
          ) {
            keepGridInputVisible(nextInput);
          }
        });
      }
    };
    const saveColumn = function saveGridPauliColumn(segment) {
      const column = periods[segment];
      if (!column || !column.loaded) {
        return Promise.reject(new Error("Periode Pauli tidak ditemukan."));
      }
      const answerPattern = new RegExp(`^[0-9]{${answerWidth}}$`);
      if (column.answers.some(function invalidGridAnswer(answer) {
        return answer !== answerPlaceholder &&
          (!answerPattern.test(answer) || Number(answer) > maxAnswerValue);
      })) {
        return Promise.reject(new Error(`Jawaban Pauli maksimal ${maxAnswerValue}. Periksa kembali jawaban.`));
      }
      const submittedVersion = column.version;
      const body = new URLSearchParams({
        action: "recruitment_pauli_save_column",
        nonce: root.dataset.saveNonce || "",
        segment: String(segment),
        answers: column.answers.join(""),
      });
      if (!sessionFinished) {
        status.textContent = "Menyimpan jawaban...";
      }
      column.queuedVersion = Math.max(column.queuedVersion, submittedVersion);
      saveQueue = saveQueue
        .catch(function continueAfterGridSaveFailure() {})
        .then(function sendGridPeriod() {
          return postAssessment(root.dataset.ajaxUrl, body);
        })
        .then(function gridPeriodSaved() {
          column.savedVersion = Math.max(column.savedVersion, submittedVersion);
          if (!sessionFinished) {
            status.textContent = "Jawaban tersimpan.";
          }
        })
        .catch(function reportGridSaveFailure(error) {
          column.queuedVersion = column.savedVersion;
          if (!sessionFinished) {
            status.textContent = error.message;
          }
          throw error;
        });
      return saveQueue;
    };
    const scheduleSave = function scheduleGridSave(segment) {
      const column = periods[segment];
      window.clearTimeout(column.saveTimer);
      if (
        column.version - Math.max(column.savedVersion, column.queuedVersion) >= 10 &&
        column.version > column.queuedVersion
      ) {
        saveColumn(segment).catch(function keepGridSaveFailureVisible() {});
        return;
      }
      column.saveTimer = window.setTimeout(function persistGridPeriod() {
        if (column.version > column.savedVersion && column.version > column.queuedVersion) {
          saveColumn(segment).catch(function keepGridSaveFailureVisible() {});
        }
      }, 2500);
    };
    const flushDirtyPeriods = function flushGridPeriodChanges() {
      const dirtyPeriods = periods
        .map(function getDirtyGridPeriod(period, index) {
          return period.loaded && period.version > period.savedVersion ? index : -1;
        })
        .filter(function validGridPeriod(index) {
          return index >= 0;
        });
      return dirtyPeriods.reduce(function saveDirtyGridPeriod(chain, segment) {
        return chain.then(function saveGridPeriod() {
          return saveColumn(segment);
        });
      }, saveQueue.catch(function continueAfterQueuedSaveFailure() {}));
    };
    const renderGrid = function renderPauliGrid(focusNext) {
      currentCells = getCells();
      nextGlobalIndex = currentCells.findIndex(function firstUnansweredCell(cell) {
        return !cell.answered;
      });
      if (nextGlobalIndex < 0) {
        nextGlobalIndex = currentCells.length;
      }
      while (nextGlobalIndex >= visibleLimit && visibleLimit < currentCells.length) {
        visibleLimit += pairsPerBatch;
      }

      const renderCount = Math.min(currentCells.length, visibleLimit);
      const columnCount = Math.ceil(renderCount / pairsPerColumn);
      const fragment = document.createDocumentFragment();
      for (let columnIndex = 0; columnIndex < columnCount; columnIndex += 1) {
        const column = document.createElement("section");
        column.className = "daw-pauli-grid__column";
        column.dataset.pauliGridColumn = String(columnIndex);
        const activeIndex = Math.min(nextGlobalIndex, Math.max(0, currentCells.length - 1));
        if (currentCells.length && Math.floor(activeIndex / pairsPerColumn) === columnIndex) {
          column.classList.add("is-active");
        }
        const heading = document.createElement("div");
        heading.className = "daw-pauli-grid__heading";
        heading.textContent = `KOL ${columnIndex + 1}`;
        column.appendChild(heading);

        const start = columnIndex * pairsPerColumn;
        const end = Math.min(start + pairsPerColumn, renderCount);
        for (let cellIndex = start; cellIndex < end; cellIndex += 1) {
          const cellData = currentCells[cellIndex];
          const cell = document.createElement("div");
          cell.className = "daw-pauli-grid__cell";
          cell.dataset.pauliGridCell = String(cellIndex);
          const question = document.createElement("span");
          question.className = "daw-pauli-grid__question";
          question.textContent = `${cellData.left} + ${cellData.right}`;
          cell.appendChild(question);

          const input = document.createElement("input");
          input.className = "daw-pauli-grid__answer";
          input.type = "text";
          input.inputMode = "numeric";
          input.maxLength = 3;
          input.autocomplete = "off";
          input.dataset.pauliCell = String(cellIndex);
          input.dataset.pauliSegment = String(cellData.segment);
          input.dataset.pauliIndex = String(cellData.index);
          input.value = cellData.answered ? String(Number(cellData.answer)) : "";
          const isLocked = sessionFinished ||
            cellIndex > nextGlobalIndex ||
            (!cellData.answered && cellIndex < nextGlobalIndex);
          input.disabled = isLocked;
          if (isLocked) {
            cell.classList.add("is-locked");
          }
          input.setAttribute(
            "aria-label",
            `Jawaban ${cellData.left} tambah ${cellData.right}, kolom ${columnIndex + 1}, baris ${cellIndex - start + 1}`
          );
          cell.appendChild(input);

          const doubt = document.createElement("button");
          doubt.className = "daw-pauli-grid__doubt";
          doubt.type = "button";
          doubt.dataset.pauliDoubt = String(cellIndex);
          doubt.textContent = "?";
          doubt.setAttribute("aria-label", "Tandai ragu");
          doubt.setAttribute("aria-pressed", String(raguCells.has(cellIndex)));
          if (raguCells.has(cellIndex)) {
            cell.classList.add("is-doubt");
          }
          cell.appendChild(doubt);
          column.appendChild(cell);
        }
        fragment.appendChild(column);
      }
      grid.replaceChildren(fragment);
      updateScoreboard();
      if (focusNext && nextGlobalIndex < renderCount) {
        focusNextCell();
      }
    };
    const maybeExtendColumn = function maybeExtendGridPeriod() {
      const currentPeriod = periods[activeSegment];
      if (
        !currentPeriod ||
        !currentPeriod.loaded ||
        currentPeriod.extending ||
        sessionFinished ||
        Date.now() >= currentPeriod.deadline * 1000 ||
        Date.now() >= Number(root.dataset.deadline || 0) * 1000
      ) {
        return;
      }
      const cursor = getLocalCursor(currentPeriod);
      const answerLimit = currentPeriod.answers.length;
      if (cursor < answerLimit - 10) {
        return;
      }

      currentPeriod.extending = true;
      const expectedCount = currentPeriod.numbers.length - 1;
      const request = function requestMoreGridPairs() {
        const body = new URLSearchParams({
          action: "recruitment_pauli_extend_column",
          nonce: root.dataset.extendNonce || "",
          segment: String(activeSegment),
          answer_count: String(expectedCount),
        });
        return saveColumn(activeSegment)
          .then(function saveBeforeGridExtension() {
            return postAssessment(root.dataset.ajaxUrl, body);
          })
          .then(function addGridPairs(response) {
            const data = response.data || {};
            const addedNumbers = Array.isArray(data.numbers) ? data.numbers.map(Number) : [];
            const addedCount = Number(data.answer_count || 0) - (currentPeriod.numbers.length - 1);
            if (
              addedCount < 1 ||
              addedCount !== addedNumbers.length ||
              addedNumbers.some(function invalidExtendedNumber(number) {
                return !Number.isInteger(number) || number < 0 || number > 9;
              })
            ) {
              throw new Error("Soal Pauli tambahan tidak valid. Muat ulang halaman.");
            }
            currentPeriod.numbers.push(...addedNumbers);
            for (let index = 0; index < addedCount; index += 1) {
              currentPeriod.answers.push(answerPlaceholder);
            }
            currentPeriod.version += 1;
            currentPeriod.extending = false;
            scheduleSave(currentPeriod.segment);
            currentCells = getCells();
            const nextInput = grid.querySelector(`[data-pauli-cell="${nextGlobalIndex}"]`);
            if (!nextInput && nextGlobalIndex < currentCells.length) {
              renderGrid(true);
            }
          })
          .catch(function reportGridExtensionFailure(error) {
            currentPeriod.extending = false;
            if (error.status !== 409 && activeSegment === currentPeriod.segment) {
              status.textContent = error.message;
            }
            if (
              activeSegment === currentPeriod.segment &&
              getLocalCursor(currentPeriod) >= currentPeriod.answers.length &&
              !sessionFinished
            ) {
              window.setTimeout(maybeExtendColumn, 2000);
            }
          });
      };
      extensionPromise = request();
    };
    const adoptLoadedPeriod = function adoptGridPeriod(segment, data) {
      const target = periods[segment];
      const numbers = Array.isArray(data.numbers) ? data.numbers.map(Number) : [];
      const answerText = String(data.answers || "");
      const loadedAnswers = [];
      for (let index = 0; index < answerText.length; index += answerWidth) {
        loadedAnswers.push(answerText.slice(index, index + answerWidth));
      }
      if (
        !target ||
        Number(data.segment) !== segment ||
        numbers.length < 2 ||
        loadedAnswers.length !== numbers.length - 1 ||
        numbers.some(function invalidLoadedGridNumber(number) {
          return !Number.isInteger(number) || number < 0 || number > 9;
        })
      ) {
        throw new Error("Data periode Pauli tidak valid. Muat ulang halaman.");
      }
      target.numbers = numbers;
      target.answers = loadedAnswers;
      target.deadline = Number(data.deadline || target.deadline);
      target.loaded = true;
      target.version = 0;
      target.savedVersion = 0;
      target.queuedVersion = 0;
    };

    const totalDeadline = Number(root.dataset.deadline || 0);
    const formatRemaining = function formatGridRemaining(deadline) {
      const remaining = Math.max(0, deadline - Math.floor(Date.now() / 1000));
      const minutes = Math.floor(remaining / 60);
      const seconds = remaining % 60;
      return `${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;
    };
    const switchPauliPeriod = function switchGridPauliPeriod() {
      if (switchInProgress) {
        return;
      }
      const previousSegment = activeSegment;
      const previousPeriod = periods[previousSegment];
      if (previousPeriod) {
        window.clearTimeout(previousPeriod.saveTimer);
      }
      if (activeSegment + 1 >= periods.length) {
        return;
      }
      switchInProgress = true;
      returnToActiveAfterCorrection = false;
      rewindCursor = null;
      const nextSegment = activeSegment + 1;
      activeSegment = nextSegment;
      setGridInputsDisabled(true);
      updatePeriodLabels();
      status.textContent = "Periode rekap berganti. Memuat soal...";
      saveQueue
        .catch(function continueAfterPeriodSaveFailure() {})
        .then(function waitForPendingExtension() {
          return extensionPromise.catch(function ignoreExpiredExtension() {});
        })
        .then(function saveGridPeriodChanges() {
          return flushDirtyPeriods();
        })
        .then(function fetchNextGridPeriod() {
          const body = new URLSearchParams({
            action: "recruitment_pauli_load_column",
            nonce: root.dataset.loadNonce || "",
            segment: String(nextSegment),
          });
          return postAssessment(root.dataset.ajaxUrl, body);
        })
        .then(function activateNextGridPeriod(response) {
          const data = response.data || {};
          if (activeSegment !== nextSegment) {
            return;
          }
          adoptLoadedPeriod(nextSegment, data);
          root.dataset.segment = String(nextSegment);
          root.dataset.segmentDeadline = String(periods[nextSegment].deadline);
          periods.slice(0, nextSegment).forEach(function closePreviousGridPeriod(period, index) {
            if (!period.loaded || index >= nextSegment) {
              return;
            }
            const answered = countAnswered(period.answers);
            if (answered < period.answers.length) {
              period.answers = period.answers.slice(0, answered);
              period.numbers = period.numbers.slice(0, answered + 1);
            }
          });
          renderGrid(true);
          status.textContent = "Periode rekap berganti. Silakan lanjut menjawab.";
          switchInProgress = false;
        })
        .catch(function reportGridPeriodLoadError(error) {
          if (activeSegment !== nextSegment) {
            return;
          }
          activeSegment = previousSegment;
          root.dataset.segment = String(previousSegment);
          updatePeriodLabels();
          switchInProgress = false;
          status.textContent = 409 === error.status
            ? "Menunggu periode rekap dimulai..."
            : `${error.message} Mencoba memuat kembali...`;
          window.setTimeout(switchPauliPeriod, 1000);
        });
    };
    const finishPauliSession = function finishGridPauliSession() {
      if (finishInProgress) {
        return;
      }
      finishInProgress = true;
      sessionFinished = true;
      renderGrid(false);
      status.textContent = "Waktu tes habis. Menyelesaikan dan menyimpan hasil...";
      extensionPromise
        .catch(function continueAfterFinalExtensionFailure() {})
        .then(flushDirtyPeriods)
        .then(function reloadAfterGridCompletion() {
          window.location.reload();
        })
        .catch(function retryGridCompletion(error) {
          if (409 === error.status) {
            window.location.reload();
            return;
          }
          status.textContent = `${error.message} Mencoba menyelesaikan kembali...`;
          finishInProgress = false;
          window.setTimeout(finishPauliSession, 2500);
        });
    };
    const acceptGridAnswer = function acceptGridPauliAnswer(input) {
      if (sessionFinished || !input || !/^[0-9]{1,3}$/.test(input.value)) {
        return;
      }
      const globalIndex = Number(input.dataset.pauliCell);
      const cellData = currentCells[globalIndex];
      if (!cellData) {
        return;
      }
      if (Number(input.value) > maxAnswerValue) {
        status.textContent = `Jawaban Pauli maksimal ${maxAnswerValue}. Periksa kembali jawaban.`;
        input.select();
        return;
      }
      const isNewAnswer = !cellData.answered;
      if (isNewAnswer) {
        returnToActiveAfterCorrection = false;
        rewindCursor = null;
      }
      if (isNewAnswer && globalIndex !== nextGlobalIndex) {
        status.textContent = "Jawab soal secara berurutan.";
        return;
      }
      if (isNewAnswer && cellData.segment !== activeSegment) {
        status.textContent = "Soal baru hanya dapat dijawab pada periode aktif.";
        return;
      }
      const column = periods[cellData.segment];
      const answer = input.value.padStart(answerWidth, "0");
      if (column.answers[cellData.index] === answer) {
        if (returnToActiveAfterCorrection) {
          returnToActiveAfterCorrection = false;
          focusNextCell();
        }
        return;
      }
      const expected = cellData.left + cellData.right;
      const previousValue = Number(cellData.answer);
      const wasCorrect = cellData.answered &&
        (previousValue === expected || previousValue === expected % 10);
      const isCorrect = Number(answer) === expected || Number(answer) === expected % 10;
      column.answers[cellData.index] = answer;
      column.version += 1;
      cellData.answer = answer;
      cellData.answered = true;
      if (isNewAnswer) {
        answeredScore += 1;
        if (isCorrect) {
          correctScore += 1;
        }
      } else if (wasCorrect !== isCorrect) {
        correctScore += isCorrect ? 1 : -1;
      }
      status.textContent = isNewAnswer ? "Jawaban diterima." : "Jawaban diperbarui.";
      input.value = String(Number(answer));
      if (isNewAnswer) {
        nextGlobalIndex = globalIndex + 1;
        const nextInput = grid.querySelector(`[data-pauli-cell="${nextGlobalIndex}"]`);
        if (nextGlobalIndex < currentCells.length && !nextInput) {
          renderGrid(true);
        } else {
          if (nextInput) {
            nextInput.disabled = false;
            const nextCell = nextInput.closest(".daw-pauli-grid__cell");
            if (nextCell) {
              nextCell.classList.remove("is-locked");
            }
          }
          updateActiveColumn();
          if (nextInput && !nextInput.disabled) {
            focusNextCell();
          } else if (nextGlobalIndex >= currentCells.length) {
            status.textContent = "Menyiapkan pasangan angka berikutnya...";
          }
        }
      } else {
        if (returnToActiveAfterCorrection) {
          returnToActiveAfterCorrection = false;
          focusNextCell();
        } else {
          input.focus({ preventScroll: true });
          input.select();
        }
      }
      displayScoreboard();
      scheduleSave(cellData.segment);
      if (isNewAnswer && cellData.segment === activeSegment) {
        maybeExtendColumn();
      }
    };

    grid.addEventListener("input", function validateGridAnswer(event) {
      const input = event.target.closest("[data-pauli-cell]");
      if (input) {
        input.value = input.value.replace(/[^0-9]/g, "").slice(0, answerWidth);
      }
    });
    grid.addEventListener("keydown", function returnToPreviousGridCell(event) {
      const input = event.target.closest("[data-pauli-cell]");
      const inputIndex = input ? Number(input.dataset.pauliCell) : -1;
      const isActiveEmptyCell =
        inputIndex === nextGlobalIndex && input && input.value === "";
      const isSelectedRewindCell =
        input &&
        rewindCursor !== null &&
        inputIndex === rewindCursor &&
        input.value !== "" &&
        input.selectionStart === 0 &&
        input.selectionEnd === input.value.length;
      if (
        !input ||
        sessionFinished ||
        !["Backspace", "Delete"].includes(event.key) ||
        (!isActiveEmptyCell && !isSelectedRewindCell)
      ) {
        return;
      }
      event.preventDefault();
      const previousIndex = rewindCursor === null ? nextGlobalIndex - 1 : rewindCursor - 1;
      const previousInput = grid.querySelector(`[data-pauli-cell="${previousIndex}"]`);
      if (!previousInput || previousInput.disabled || previousInput.value === "") {
        status.textContent = "Tidak ada jawaban sebelumnya untuk diperbaiki.";
        return;
      }
      rewindCursor = previousIndex;
      returnToActiveAfterCorrection = true;
      previousInput.focus({ preventScroll: true });
      previousInput.select();
      keepGridInputVisible(previousInput);
      status.textContent = "Perbaiki jawaban sebelumnya, lalu tekan Enter.";
    });
    grid.addEventListener("keydown", function confirmGridAnswer(event) {
      const input = event.target.closest("[data-pauli-cell]");
      if (input && "Enter" === event.key) {
        event.preventDefault();
        acceptGridAnswer(input);
      }
    });
    grid.addEventListener("click", function toggleGridDoubt(event) {
      const button = event.target.closest("[data-pauli-doubt]");
      if (!button) {
        return;
      }
      const index = Number(button.dataset.pauliDoubt);
      if (raguCells.has(index)) {
        raguCells.delete(index);
      } else {
        raguCells.add(index);
      }
      const cell = button.closest(".daw-pauli-grid__cell");
      const marked = raguCells.has(index);
      if (cell) {
        cell.classList.toggle("is-doubt", marked);
      }
      button.setAttribute("aria-pressed", String(marked));
    });

    const refreshPauliTimers = function refreshGridPauliTimers() {
      if (segmentTimer) {
        segmentTimer.textContent = formatRemaining(periods[activeSegment].deadline);
      }
      if (totalTimer) {
        totalTimer.textContent = formatRemaining(totalDeadline);
      }
      const now = Math.floor(Date.now() / 1000);
      if (now >= totalDeadline) {
        finishPauliSession();
        return;
      }
      if (now >= periods[activeSegment].deadline && activeSegment + 1 < periods.length) {
        switchPauliPeriod();
      }
      window.setTimeout(refreshPauliTimers, 1000);
    };

    updatePeriodLabels();
    renderGrid(true);
    refreshPauliTimers();
  }

  function setupPauliSequentialAssessment() {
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
    const previousQuestion = root.querySelector("[data-pauli-previous-question]");
    const previousAnswer = root.querySelector("[data-pauli-previous]");
    const leftNumber = root.querySelector("[data-pauli-left]");
    const rightNumber = root.querySelector("[data-pauli-right]");
    const correctCount = root.querySelector("[data-pauli-correct]");
    const incorrectCount = root.querySelector("[data-pauli-incorrect]");
    const answeredCount = root.querySelector("[data-pauli-answered]");
    const answerWidth = Number(root.dataset.answerWidth || 1);
    const answerPlaceholder = "-".repeat(answerWidth);
    if (!status) {
      return;
    }
    let periods;
    try {
      periods = JSON.parse(root.dataset.periods || "[]");
    } catch (error) {
      status.textContent = "Data periode Pauli tidak dapat dibaca.";
      return;
    }
    if (
      !form ||
      !payload ||
      !status ||
      !currentAnswer ||
      !leftNumber ||
      !rightNumber ||
      !Array.isArray(periods) ||
      ![1, 3].includes(answerWidth) ||
      payload.value.length % answerWidth !== 0
    ) {
      return;
    }

    periods = periods.map(function normalizePauliPeriod(period, index) {
      const numbers = Array.isArray(period.numbers)
        ? period.numbers.map(Number)
        : [];
      const answerText = String(period.answers || "");
      const answers = [];
      for (let answerIndex = 0; answerIndex < answerText.length; answerIndex += answerWidth) {
        answers.push(answerText.slice(answerIndex, answerIndex + answerWidth));
      }
      return {
        segment: Number(period.segment ?? index),
        deadline: Number(period.deadline || 0),
        numbers,
        answers,
        loaded: numbers.length > 1,
        version: 0,
        savedVersion: 0,
        queuedVersion: 0,
        saveTimer: 0,
        extending: false,
      };
    });
    let activeSegment = Number(root.dataset.segment || 0);
    if (
      !periods[activeSegment] ||
      !periods[activeSegment].loaded ||
      periods.some(function invalidPeriod(period) {
        if (!period.loaded) {
          return period.numbers.length !== 0 || period.answers.length !== 0;
        }
        return period.numbers.length < 2 ||
          period.answers.length !== period.numbers.length - 1 ||
          period.numbers.some(function invalidNumber(number) {
            return !Number.isInteger(number) || number < 0 || number > 9;
          });
      })
    ) {
      status.textContent = "Data soal Pauli tidak sesuai. Muat ulang halaman atau hubungi tim HR.";
      return;
    }

    const activeAnswers = [];
    for (let index = 0; index < payload.value.length; index += answerWidth) {
      activeAnswers.push(payload.value.slice(index, index + answerWidth));
    }
    if (activeAnswers.length !== periods[activeSegment].answers.length) {
      status.textContent = "Data jawaban Pauli tidak sesuai. Muat ulang halaman.";
      return;
    }
    periods[activeSegment].answers = activeAnswers;
    let period = periods[activeSegment];
    let answers = period.answers;
    let numberSequence = period.numbers;
    let answerLimit = answers.length;
    let cursor = Math.min(Number(root.dataset.cursor || 0), answerLimit);
    let correct = Number(root.dataset.correct || 0);
    let incorrect = Number(root.dataset.incorrect || 0);
    let answered = correct + incorrect;
    let saveQueue = Promise.resolve();
    let sessionFinished = false;
    let finishInProgress = false;
    const segmentLabel = root.querySelector("[data-pauli-period-label]");
    const periodCount = root.querySelector("[data-pauli-period-count]");
    const setAnswerControlsDisabled = function setAnswerControlsDisabled(disabled) {
      root
        .querySelectorAll("[data-pauli-key], [data-pauli-clear], [data-pauli-confirm]")
        .forEach(function setDisabled(button) {
          button.disabled = disabled;
        });
    };
    const updatePeriodLabels = function updatePauliPeriodLabels() {
      if (segmentLabel) {
        segmentLabel.textContent =
          `TES PAULI · PERIODE REKAP ${activeSegment + 1} DARI ${periods.length}`;
      }
      if (periodCount) {
        periodCount.textContent = `${activeSegment + 1} / ${periods.length} periode`;
      }
    };
    const saveColumn = function savePauliColumn(segment) {
      const column = periods[segment];
      if (!column) {
        return Promise.reject(new Error("Periode Pauli tidak ditemukan."));
      }
      const submittedVersion = column.version;
      const submittedAnswers = column.answers.join("");
      column.queuedVersion = Math.max(column.queuedVersion, submittedVersion);
      const body = new URLSearchParams({
        action: "recruitment_pauli_save_column",
        nonce: root.dataset.saveNonce || "",
        segment: String(segment),
        answers: submittedAnswers,
      });
      if (segment === activeSegment && !sessionFinished) {
        status.textContent = "Menyimpan jawaban...";
      }
      saveQueue = saveQueue
        .catch(function continueAfterPreviousSaveFailure() {})
        .then(function sendColumn() {
          return postAssessment(root.dataset.ajaxUrl, body);
        })
        .then(function savedColumn() {
          column.savedVersion = Math.max(column.savedVersion, submittedVersion);
          if (segment === activeSegment && !sessionFinished) {
            status.textContent = "Jawaban tersimpan.";
          }
        })
        .catch(function reportColumnError(error) {
          column.queuedVersion = column.savedVersion;
          if (segment === activeSegment && !sessionFinished) {
            status.textContent = error.message;
          }
          throw error;
        });
      return saveQueue;
    };
    const loadPauliPeriod = function loadPauliPeriod(segment) {
      const body = new URLSearchParams({
        action: "recruitment_pauli_load_column",
        nonce: root.dataset.loadNonce || "",
        segment: String(segment),
      });
      return postAssessment(root.dataset.ajaxUrl, body).then(function receivePauliPeriod(response) {
        const data = response.data || {};
        const target = periods[segment];
        const numbers = Array.isArray(data.numbers) ? data.numbers.map(Number) : [];
        const answerText = String(data.answers || "");
        const loadedAnswers = [];
        for (let index = 0; index < answerText.length; index += answerWidth) {
          loadedAnswers.push(answerText.slice(index, index + answerWidth));
        }
        if (
          !target ||
          Number(data.segment) !== segment ||
          numbers.length < 2 ||
          loadedAnswers.length !== numbers.length - 1 ||
          numbers.some(function invalidLoadedNumber(number) {
            return !Number.isInteger(number) || number < 0 || number > 9;
          })
        ) {
          throw new Error("Data periode Pauli tidak valid. Muat ulang halaman.");
        }
        target.numbers = numbers;
        target.answers = loadedAnswers;
        target.deadline = Number(data.deadline || target.deadline);
        target.loaded = true;
        target.cursor = Number(data.cursor || 0);
        target.metrics = {
          answered: Number(data.answered || 0),
          correct: Number(data.correct || 0),
          incorrect: Number(data.incorrect || 0),
        };
        return data;
      });
    };
    const maybeExtendColumn = function maybeExtendPauliColumn() {
      const currentPeriod = periods[activeSegment];
      if (
        !currentPeriod ||
        !currentPeriod.loaded ||
        currentPeriod.extending ||
        sessionFinished ||
        Date.now() >= currentPeriod.deadline * 1000 ||
        Date.now() >= Number(root.dataset.deadline || 0) * 1000
      ) {
        return;
      }
      const lead = Math.min(10, Math.max(3, Math.floor(answerLimit / 5)));
      if (cursor < answerLimit - lead) {
        return;
      }

      currentPeriod.extending = true;
      const expectedCount = currentPeriod.numbers.length - 1;
      const extend = function requestMorePauliPairs() {
        const body = new URLSearchParams({
          action: "recruitment_pauli_extend_column",
          nonce: root.dataset.extendNonce || "",
          segment: String(activeSegment),
          answer_count: String(expectedCount),
        });
        return saveColumn(activeSegment)
          .then(function persistCurrentColumn() {
            return postAssessment(root.dataset.ajaxUrl, body);
          })
          .then(function applyPauliExtension(response) {
            const data = response.data || {};
            const addedNumbers = Array.isArray(data.numbers)
              ? data.numbers.map(Number)
              : [];
            const addedCount = Number(data.answer_count || 0) - (currentPeriod.numbers.length - 1);
            if (
              addedCount < 0 ||
              addedCount !== addedNumbers.length ||
              addedNumbers.some(function invalidAddedNumber(number) {
                return !Number.isInteger(number) || number < 0 || number > 9;
              })
            ) {
              throw new Error("Soal Pauli tambahan tidak valid. Muat ulang halaman.");
            }
            currentPeriod.numbers.push(...addedNumbers);
            for (let index = 0; index < addedCount; index += 1) {
              currentPeriod.answers.push(answerPlaceholder);
            }
            currentPeriod.extending = false;
            if (activeSegment === currentPeriod.segment) {
              period = currentPeriod;
              answers = period.answers;
              numberSequence = period.numbers;
              answerLimit = answers.length;
              payload.value = answers.join("");
              updateProblem();
              if (cursor < answerLimit - 10) {
                status.textContent = "Soal tambahan siap. Silakan lanjut.";
              }
              saveColumn(activeSegment).catch(function keepExtensionSaveFailureVisible() {});
            }
          })
          .catch(function reportExtensionError(error) {
            currentPeriod.extending = false;
            if (error.status !== 409 && activeSegment === currentPeriod.segment) {
              status.textContent = error.message;
            }
            if (cursor >= answerLimit && activeSegment === currentPeriod.segment && !sessionFinished) {
              window.setTimeout(maybeExtendColumn, 2500);
            }
          });
      };
      extend();
    };
    const updateProblem = function updateProblem() {
      root.dataset.cursor = String(cursor);
      if (!period.loaded) {
        leftNumber.textContent = "—";
        rightNumber.textContent = "—";
        currentAnswer.value = "";
        status.textContent = "Memuat periode rekap berikutnya...";
        setAnswerControlsDisabled(true);
        if (previousQuestion) {
          previousQuestion.disabled = true;
        }
        return;
      }
      if (cursor >= answerLimit || cursor + 1 >= numberSequence.length) {
        leftNumber.textContent = "—";
        rightNumber.textContent = "—";
        currentAnswer.value = "";
        status.textContent = period.extending
          ? "Menyiapkan pasangan angka berikutnya..."
          : "Menyiapkan pasangan angka berikutnya. Harap tunggu.";
        setAnswerControlsDisabled(true);
        maybeExtendColumn();
      } else {
        leftNumber.textContent = String(numberSequence[cursor]);
        rightNumber.textContent = String(numberSequence[cursor + 1]);
        currentAnswer.value =
          answers[cursor] === answerPlaceholder ? "" : answers[cursor];
        setAnswerControlsDisabled(sessionFinished);
        maybeExtendColumn();
      }
      if (previousAnswer) {
        const answer = cursor > 0 ? answers[cursor - 1] : answerPlaceholder;
        previousAnswer.textContent =
          answer !== answerPlaceholder ? String(Number(answer)) : "—";
      }
      if (previousQuestion) {
        previousQuestion.disabled = sessionFinished || cursor <= 0;
      }
    };
    const adoptLoadedPeriod = function adoptLoadedPauliPeriod(segment, data) {
      activeSegment = segment;
      period = periods[segment];
      answers = period.answers;
      numberSequence = period.numbers;
      answerLimit = answers.length;
      cursor = Math.min(Number(data.cursor || 0), answerLimit);
      correct = Number(data.correct || 0);
      incorrect = Number(data.incorrect || 0);
      answered = Number(data.answered || 0);
      root.dataset.segment = String(segment);
      root.dataset.segmentDeadline = String(period.deadline);
      root.dataset.cursor = String(cursor);
      root.dataset.correct = String(correct);
      root.dataset.incorrect = String(incorrect);
      payload.value = answers.join("");
      if (correctCount) {
        correctCount.textContent = String(correct);
      }
      if (incorrectCount) {
        incorrectCount.textContent = String(incorrect);
      }
      if (answeredCount) {
        answeredCount.textContent = String(answered);
      }
      updatePeriodLabels();
      updateProblem();
    };
    const scheduleSave = function scheduleSave() {
      const currentPeriod = periods[activeSegment];
      window.clearTimeout(currentPeriod.saveTimer);
      if (
        currentPeriod.version - currentPeriod.savedVersion >= 10 &&
        currentPeriod.version > currentPeriod.queuedVersion
      ) {
        saveColumn(activeSegment).catch(function keepFailureVisible() {});
        return;
      }
      currentPeriod.saveTimer = window.setTimeout(function persistPauliColumn() {
        if (
          currentPeriod.version > currentPeriod.savedVersion &&
          currentPeriod.version > currentPeriod.queuedVersion
        ) {
          saveColumn(currentPeriod.segment).catch(function keepFailureVisible() {});
        }
      }, 2500);
    };
    const enterDigit = function enterPauliDigit(digit) {
      if (!sessionFinished && cursor < answerLimit && currentAnswer.value.length < answerWidth) {
        currentAnswer.value += digit;
      }
    };
    const acceptAnswer = function acceptAnswer() {
      if (sessionFinished || !/^[0-9]{1,3}$/.test(currentAnswer.value) || cursor >= answerLimit) {
        return;
      }
      const answer = currentAnswer.value.padStart(answerWidth, "0");
      const previous = answers[cursor];
      const previousWasAnswered = previous !== answerPlaceholder;
      const expected = numberSequence[cursor] + numberSequence[cursor + 1];
      const enteredValue = Number(currentAnswer.value);
      const isCorrect = enteredValue === expected || enteredValue === expected % 10;
      const wasCorrect =
        previousWasAnswered &&
        (Number(previous) === expected || Number(previous) === expected % 10);
      answers[cursor] = answer;
      payload.value = answers.join("");
      if (isCorrect !== wasCorrect) {
        correct += isCorrect ? 1 : -1;
      }
      if (!previousWasAnswered) {
        answered += 1;
      }
      incorrect = answered - correct;
      cursor += 1;
      period.version += 1;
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
        answeredCount.textContent = String(answered);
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
        if (!sessionFinished) {
          currentAnswer.value = "";
        }
        return;
      }
      if (event.target.closest("[data-pauli-confirm]")) {
        acceptAnswer();
        return;
      }
      if (event.target.closest("[data-pauli-previous-question]")) {
        if (!sessionFinished && cursor > 0) {
          cursor -= 1;
          updateProblem();
          status.textContent = "Perbaiki jawaban ini, lalu konfirmasi untuk melanjutkan.";
        }
      }
    });
    root.addEventListener("keydown", function handlePauliKeyboard(event) {
      if (/^[0-9]$/.test(event.key)) {
        event.preventDefault();
        enterDigit(event.key);
      } else if ("Backspace" === event.key) {
        event.preventDefault();
        if (!sessionFinished) {
          currentAnswer.value = currentAnswer.value.slice(0, -1);
        }
      } else if ("Enter" === event.key) {
        event.preventDefault();
        acceptAnswer();
      }
    });
    form.addEventListener("submit", function preventPauliFormSubmit(event) {
      event.preventDefault();
      acceptAnswer();
    });

    const totalDeadline = Number(root.dataset.deadline || 0);
    const formatRemaining = function formatRemaining(deadline) {
      const remaining = Math.max(0, deadline - Math.floor(Date.now() / 1000));
      const minutes = Math.floor(remaining / 60);
      const seconds = remaining % 60;
      return `${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;
    };
    const switchPauliPeriod = function switchPauliPeriod() {
      const previousPeriod = periods[activeSegment];
      const previousSegment = activeSegment;
      window.clearTimeout(previousPeriod.saveTimer);
      if (activeSegment + 1 >= periods.length) {
        return;
      }
      activeSegment += 1;
      period = periods[activeSegment];
      answers = period.answers;
      numberSequence = period.numbers;
      answerLimit = 0;
      cursor = 0;
      root.dataset.segment = String(activeSegment);
      root.dataset.segmentDeadline = String(period.deadline);
      root.dataset.cursor = "0";
      payload.value = "";
      currentAnswer.value = "";
      leftNumber.textContent = "—";
      rightNumber.textContent = "—";
      if (previousAnswer) {
        previousAnswer.textContent = "—";
      }
      if (previousQuestion) {
        previousQuestion.disabled = true;
      }
      updatePeriodLabels();
      setAnswerControlsDisabled(true);
      status.textContent = "Periode rekap berganti. Memuat soal...";

      let savePreviousPeriod = saveQueue.catch(function continueAfterPreviousSaveFailure() {});
      if (previousPeriod.version > previousPeriod.savedVersion) {
        savePreviousPeriod = savePreviousPeriod.then(function saveLastPeriodAnswers() {
          return saveColumn(previousSegment);
        });
      }
      let previousSaveError = "";
      savePreviousPeriod = savePreviousPeriod.catch(function reportPreviousPeriodSaveError(error) {
        previousSaveError = error.message;
      });
      const loadAndActivate = function loadAndActivatePauliPeriod() {
        loadPauliPeriod(activeSegment)
          .then(function activateLoadedPeriod(data) {
            if (activeSegment !== period.segment) {
              return;
            }
            adoptLoadedPeriod(activeSegment, data);
            status.textContent = previousSaveError
              ? `Jawaban periode sebelumnya belum tersimpan: ${previousSaveError}`
              : "Periode rekap berganti. Silakan lanjut menjawab.";
          })
          .catch(function retryLoadingPauliPeriod(error) {
            if (activeSegment !== period.segment) {
              return;
            }
            status.textContent = 409 === error.status
              ? "Menunggu periode rekap dimulai..."
              : `${error.message} Mencoba memuat kembali...`;
            window.setTimeout(loadAndActivate, 1000);
          });
      };
      savePreviousPeriod.then(loadAndActivate);
    };
    const finishPauliSession = function finishPauliSession() {
      if (finishInProgress) {
        return;
      }
      finishInProgress = true;
      sessionFinished = true;
      setAnswerControlsDisabled(true);
      const finalSegment = periods.length - 1;
      if (finalSegment < 0) {
        status.textContent = "Periode Pauli tidak tersedia. Hubungi tim HR.";
        return;
      }
      activeSegment = finalSegment;
      period = periods[activeSegment];
      root.dataset.segment = String(activeSegment);
      root.dataset.segmentDeadline = String(period.deadline);
      status.textContent = "Waktu tes habis. Menyelesaikan dan menyimpan hasil...";
      const loadFinalPeriod = period.loaded
        ? Promise.resolve(null)
        : loadPauliPeriod(activeSegment);
      loadFinalPeriod
        .then(function prepareFinalPauliColumn(data) {
          if (data) {
            adoptLoadedPeriod(activeSegment, data);
          }
          answers = period.answers;
          numberSequence = period.numbers;
          answerLimit = answers.length;
          payload.value = answers.join("");
          return saveColumn(activeSegment);
        })
        .then(function reloadAfterPauliCompletion() {
          window.location.reload();
        })
        .catch(function retryPauliCompletion(error) {
          if (409 === error.status) {
            window.location.reload();
            return;
          }
          status.textContent = `${error.message} Mencoba menyelesaikan kembali...`;
          finishInProgress = false;
          window.setTimeout(finishPauliSession, 2500);
        });
    };
    const refreshPauliTimers = function refreshPauliTimers() {
      if (segmentTimer) {
        segmentTimer.textContent = formatRemaining(period.deadline);
      }
      if (totalTimer) {
        totalTimer.textContent = formatRemaining(totalDeadline);
      }
      const now = Math.floor(Date.now() / 1000);
      if (now >= totalDeadline) {
        finishPauliSession();
        return;
      }
      if (now >= period.deadline && activeSegment + 1 < periods.length) {
        switchPauliPeriod();
      }
      window.setTimeout(refreshPauliTimers, 1000);
    };
    updatePeriodLabels();
    updateProblem();
    refreshPauliTimers();
  }

  function setupPersonalityAssessment() {
    const root = document.querySelector("[data-personality-assessment]");
    if (!root) {
      return;
    }

    const form = root.querySelector("[data-personality-form]");
    const status = root.querySelector("[data-personality-save-status]");
    const warning = root.querySelector("[data-personality-validation-warning]");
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
    const deadline = Number(root.dataset.deadline || 0);
    let deadlineReached = deadline > 0 && Math.floor(Date.now() / 1000) >= deadline;
    let deadlineSubmitAttempted = false;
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
    const focusFirstUnansweredQuestion = function focusFirstUnansweredPersonalityQuestion() {
      const firstUnansweredIndex = questions.findIndex(function findUnansweredQuestion(question) {
        return !savedQuestions.has(question.dataset.personalityQuestion || "");
      });
      if (firstUnansweredIndex < 0) {
        if (warning) {
          warning.hidden = true;
        }
        return false;
      }
      if (warning) {
        warning.textContent = "Masih ada soal yang belum terjawab. Lengkapi semua soal sebelum menyelesaikan tes.";
        warning.hidden = false;
      }
      showQuestion(firstUnansweredIndex);
      questions[firstUnansweredIndex]
        .querySelector("[data-personality-answer]:not(:disabled)")
        ?.focus();
      return true;
    };
    let saveQueue = Promise.resolve();
    let completionSubmitting = false;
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
          if (warning && !warning.hidden) {
            if (savedQuestions.size === questions.length) {
              warning.hidden = true;
              form.requestSubmit();
            } else {
              focusFirstUnansweredQuestion();
            }
            return;
          }
          if (questionIndex === questions.length - 1) {
            if (savedQuestions.size === questions.length) {
              form.requestSubmit();
            } else {
              focusFirstUnansweredQuestion();
            }
            return;
          }
          showQuestion(questionIndex + 1);
        })
        .catch(function keepPersonalitySaveErrorVisible() {});
    });

    form.addEventListener("submit", function waitForPersonalitySaves(event) {
      event.preventDefault();
      if (completionSubmitting) {
        return;
      }
      if (deadline > 0 && Math.floor(Date.now() / 1000) >= deadline) {
        deadlineReached = true;
      }
      if (!deadlineReached && focusFirstUnansweredQuestion()) {
        return;
      }
      completionSubmitting = true;
      if (finishButton) {
        finishButton.disabled = true;
      }
      status.textContent = deadlineReached
        ? "Waktu habis. Mengumpulkan jawaban yang tersimpan..."
        : "Menyelesaikan tes...";
      const pendingSaves = deadlineReached
        ? saveQueue.catch(function continueAfterExpiredSaveFailure() {})
        : saveQueue;
      pendingSaves
        .then(function submitPersonalityForm() {
          if (deadline > 0 && Math.floor(Date.now() / 1000) >= deadline) {
            deadlineReached = true;
          }
          if (!deadlineReached && focusFirstUnansweredQuestion()) {
            completionSubmitting = false;
            if (finishButton) {
              finishButton.disabled = false;
            }
            return;
          }
          HTMLFormElement.prototype.submit.call(form);
        })
        .catch(function keepPersonalitySubmitAvailableAfterSaveFailure() {
          completionSubmitting = false;
          if (finishButton) {
            finishButton.disabled = false;
          }
        });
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

    const timer = document.querySelector("[data-personality-timer]");
    if (timer && deadline > 0) {
      const updateTimer = function updatePersonalityCountdown() {
        if (!document.documentElement.contains(root)) {
          return;
        }
        const remaining = Math.max(0, deadline - Math.floor(Date.now() / 1000));
        const hours = Math.floor(remaining / 3600);
        const minutes = Math.floor((remaining % 3600) / 60);
        const seconds = remaining % 60;
        timer.textContent = hours > 0
          ? `${String(hours).padStart(2, "0")}:${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`
          : `${String(Math.floor(remaining / 60)).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;
        if (remaining === 0) {
          deadlineReached = true;
          if (!deadlineSubmitAttempted) {
            deadlineSubmitAttempted = true;
            if (warning) {
              warning.textContent = "Waktu tes habis. Jawaban kosong dihitung sebagai tidak dijawab.";
              warning.hidden = false;
            }
            form.requestSubmit();
          }
          return;
        }
        window.setTimeout(updateTimer, 1000);
      };
      updateTimer();
    }
    showQuestion(currentIndex);
    if (warning && !warning.hidden) {
      questions[currentIndex]?.querySelector("[data-personality-answer]:not(:disabled)")?.focus();
    }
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
      const previewBadge = identityCapture.querySelector(
        "[data-proctoring-preview-badge]",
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
      let isCapturing = false;

      async function takePhoto() {
        if (isCapturing || !stream || !video || !video.videoWidth || !video.videoHeight) {
          return;
        }
        isCapturing = true;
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
        if (captureButton) captureButton.style.display = "none";
        if (confirmGroup) confirmGroup.style.display = "flex";
        if (confirmSubmitButton) confirmSubmitButton.disabled = false;
        if (retakeButton) retakeButton.disabled = false;
        if (status) {
          status.textContent =
            "Foto berhasil diambil! Periksa kejelasan foto di atas, lalu tekan konfirmasi untuk lanjut ke tes.";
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
              captureButton.disabled = false;
              captureButton.classList.add("is-ready");
              captureButton.textContent = "📸 Ambil Foto";
            }
            if (confirmGroup) confirmGroup.style.display = "none";

            isCapturing = false;
            status.textContent =
              "Kamera aktif. Posisikan wajah dan sisi depan KTP, lalu tekan Ambil Foto saat sudah pas.";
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
          isCapturing = false;
          capturedBlob = null;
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
            captureButton.disabled = false;
            captureButton.classList.add("is-ready");
            captureButton.textContent = "📸 Ambil Foto";
          }
          if (overlay) {
            overlay.hidden = false;
            overlay.style.display = "flex";
          }
          if (video) {
            video.hidden = false;
            video.style.display = "block";
          }
          if (error) error.hidden = true;

          if (!stream || !stream.active) {
            startCamera();
          } else {
            status.textContent =
              "Kamera aktif. Posisikan wajah dan sisi depan KTP, lalu tekan Ambil Foto saat sudah pas.";
          }
        }

        function proceedToSubtest(redirectUrl = "") {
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
