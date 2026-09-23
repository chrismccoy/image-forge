(function () {
    "use strict";

    var D = window.ImgForgeData || {};
    var i18n = D.i18n || {};

    var promptCache = { data: null, inflight: null };

    var VAR_PATTERN = /\[\s*([^\[\]{}]+?)\s*\]|\{\s*([^\[\]{}]+?)\s*\}/g;

    var VAR_TEST = /\[\s*([^\[\]{}]+?)\s*\]|\{\s*([^\[\]{}]+?)\s*\}/;

    function hasUnfilled(text) {
        return VAR_TEST.test(String(text));
    }

    function get(url) {
        return fetch(url, {
            method: "GET",
            credentials: "same-origin",
            headers: { "X-WP-Nonce": D.nonce },
        }).then(function (res) {
            if (!res.ok) {
                throw new Error(i18n.error);
            }
            return res.json();
        });
    }

    /**
     * The saved prompts, fetched once per page.
     */
    function fetchPrompts() {
        if (promptCache.data) {
            return Promise.resolve(promptCache.data);
        }
        if (promptCache.inflight) {
            return promptCache.inflight;
        }

        promptCache.inflight = get(D.promptsUrl)
            .then(function (list) {
                promptCache.data = Array.isArray(list) ? list : [];
                promptCache.inflight = null;
                return promptCache.data;
            })
            .catch(function (err) {
                promptCache.inflight = null;
                throw err;
            });

        return promptCache.inflight;
    }

    function findPrompt(prompts, id) {
        for (var i = 0; i < prompts.length; i++) {
            if (String(prompts[i].id) === String(id)) {
                return prompts[i];
            }
        }
        return null;
    }

    /**
     * Replace every placeholder with its typed value.
     */
    function fillPrompt(text, values) {
        return text.replace(VAR_PATTERN, function (match, square, curly) {
            var name = square !== undefined ? square : curly;
            var key = name.trim().toLowerCase();
            return Object.prototype.hasOwnProperty.call(values, key) ? values[key] : match;
        });
    }

    function ready(fn) {
        if (document.readyState !== "loading") {
            fn();
        } else {
            document.addEventListener("DOMContentLoaded", fn);
        }
    }

    function post(url, payload) {
        return fetch(url, {
            method: "POST",
            credentials: "same-origin",
            headers: {
                "Content-Type": "application/json",
                "X-WP-Nonce": D.nonce,
            },
            body: JSON.stringify(payload),
        }).then(function (res) {
            return res.json().then(function (body) {
                if (!res.ok) {
                    var message = body && body.message ? body.message : i18n.error;
                    throw new Error(message);
                }
                return body;
            });
        });
    }

    ready(function () {
        var promptSelect = document.getElementById("imgforge-prompt-select");
        var promptField = document.getElementById("imgforge-prompt");
        var modelSelect = document.getElementById("imgforge-model");
        var sizeSelect = document.getElementById("imgforge-size");
        var generateBtn = document.getElementById("imgforge-generate-btn");
        var statusEl = document.getElementById("imgforge-status");
        var resultEl = document.getElementById("imgforge-result");
        var imageEl = document.getElementById("imgforge-image");
        var saveBtn = document.getElementById("imgforge-save-btn");
        var viewLink = document.getElementById("imgforge-view-link");
        var placeholderEl = document.getElementById("imgforge-placeholder");
        var varsEl = document.getElementById("imgforge-vars");

        if (!generateBtn) {
            return;
        }

        var currentToken = null;
        var currentPrompt = "";

        var missingKey = generateBtn.disabled;
        var busy = false;

        function setStatus(message, type) {
            statusEl.textContent = message || "";
            statusEl.className = "imgforge-status" + (type ? " is-" + type : "");
        }

        /**
         * Generating is only allowed once the prompt has no blanks left in it
         */
        function refreshGenerateBtn() {
            generateBtn.disabled = missingKey || busy || hasUnfilled(promptField.value);
        }

        promptField.addEventListener("input", refreshGenerateBtn);

        /**
         * Show a field per placeholder.
         */
        function showVarFields(record) {
            var inputs = [];
            var heading = document.createElement("h2");
            heading.className = "imgforge-vars-title";
            heading.textContent = i18n.fillIn;
            varsEl.appendChild(heading);

            record.vars.forEach(function (variable, index) {
                var id = "imgforge-var-" + index;

                var field = document.createElement("div");
                field.className = "imgforge-field imgforge-var";

                var label = document.createElement("label");
                label.setAttribute("for", id);
                label.textContent = variable.label;

                var input = document.createElement("input");
                input.type = "text";
                input.id = id;
                input.dataset.varKey = variable.key;

                field.appendChild(label);
                field.appendChild(input);
                varsEl.appendChild(field);
                inputs.push(input);
            });

            function render() {
                var values = {};
                inputs.forEach(function (input) {
                    var value = input.value.trim();
                    if ("" !== value) {
                        values[input.dataset.varKey] = value;
                    }
                });
                promptField.value = fillPrompt(record.prompt, values);
                refreshGenerateBtn();
            }

            inputs.forEach(function (input) {
                input.addEventListener("input", render);
            });

            render();
            varsEl.hidden = false;

            if (inputs.length) {
                inputs[0].focus();
            }
        }

        function clearVarFields() {
            if (!varsEl) {
                return;
            }
            varsEl.textContent = "";
            varsEl.hidden = true;
        }

        /**
         * Put the saved prompts into the selector.
         */
        function fillPromptSelect(prompts) {
            promptSelect.textContent = "";

            var placeholder = document.createElement("option");
            placeholder.value = "";
            placeholder.textContent = prompts.length ? i18n.pickPrompt : i18n.noPrompts;
            promptSelect.appendChild(placeholder);

            prompts.forEach(function (record) {
                var option = document.createElement("option");
                option.value = String(record.id);
                option.textContent = record.name;
                promptSelect.appendChild(option);
            });

            promptSelect.disabled = !prompts.length;
        }

        if (promptSelect) {
            fetchPrompts()
                .then(fillPromptSelect)
                .catch(function (err) {
                    setStatus(err.message || i18n.error, "error");
                });

            promptSelect.addEventListener("change", function () {
                clearVarFields();

                var record = findPrompt(promptCache.data || [], promptSelect.value);
                if (!record) {
                    return;
                }

                if (!varsEl || !record.vars || !record.vars.length) {
                    promptField.value = record.prompt;
                    refreshGenerateBtn();
                    return;
                }

                showVarFields(record);
            });
        }

        generateBtn.addEventListener("click", function () {
            var prompt = (promptField.value || "").trim();
            if (!prompt) {
                setStatus(i18n.emptyError, "error");
                return;
            }

            currentToken = null;
            resultEl.hidden = true;
            viewLink.hidden = true;
            if (placeholderEl) {
                placeholderEl.hidden = false;
                placeholderEl.classList.add("is-loading");
            }
            busy = true;
            generateBtn.disabled = true;
            generateBtn.textContent = i18n.generating;
            setStatus(i18n.generating);

            post(D.generateUrl, {
                prompt: prompt,
                model: modelSelect ? modelSelect.value : "",
                size: sizeSelect ? sizeSelect.value : "",
            })
                .then(function (body) {
                    imageEl.src = body.url;
                    currentToken = body.token;
                    currentPrompt = prompt;
                    if (placeholderEl) {
                        placeholderEl.hidden = true;
                    }
                    resultEl.hidden = false;
                    saveBtn.disabled = false;
                    saveBtn.textContent = i18n.save;
                    setStatus("");
                })
                .catch(function (err) {
                    setStatus(err.message || i18n.error, "error");
                })
                .then(function () {
                    if (placeholderEl) {
                        placeholderEl.classList.remove("is-loading");
                    }
                    busy = false;
                    generateBtn.textContent = i18n.generate;
                    refreshGenerateBtn();
                });
        });

        saveBtn.addEventListener("click", function () {
            if (!currentToken) {
                return;
            }
            saveBtn.disabled = true;
            saveBtn.textContent = i18n.saving;
            setStatus(i18n.saving);

            post(D.saveUrl, { token: currentToken, prompt: currentPrompt })
                .then(function (body) {
                    setStatus(i18n.saved, "success");
                    if (body.url) {
                        imageEl.src = body.url;
                    }
                    if (body.attachment_id) {
                        viewLink.href = "post.php?post=" + body.attachment_id + "&action=edit";
                        viewLink.hidden = false;
                    }
                    currentToken = null;
                    saveBtn.textContent = i18n.saved;
                })
                .catch(function (err) {
                    setStatus(err.message || i18n.error, "error");
                    saveBtn.disabled = false;
                    saveBtn.textContent = i18n.save;
                });
        });
    });
})();
