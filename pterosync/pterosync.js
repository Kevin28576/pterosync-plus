$(document).ajaxSuccess(function (e, jqxhr, settings) {
    if (typeof settings.data === 'string') {
        var data = settings.data.split('&').reduce(function (obj, param) {
            var parts = param.split('=');
            obj[decodeURIComponent(parts[0])] = decodeURIComponent(parts[1]);
            return obj;
        }, {});

        // Check if the 'module' key is 'pterosync'
        if (data.module === 'pterosync') {
            if (settings.url.includes('configproducts.php')) {
                loadAdminConfigProducts();
            }
        }
    }
});

function loadSelect2(element, intSelect2) {
    const cNestIdElement = $(`#${element}`);
    if (cNestIdElement.length) {
        let tdParent = cNestIdElement.closest('td');
        const fieldareaElement = tdParent.next('td');
        if (fieldareaElement.length && fieldareaElement.hasClass('fieldarea')) {
            const selectElement = fieldareaElement.find('select');
            if (selectElement.length) {
                if (intSelect2) {
                    const selectName = selectElement.attr('name');
                    $(`[name="${selectName}"]`).select2();
                }
                return selectElement;
            }
        }
    }
    return false;
}

function filterEggs(eggElement, nestId) {
    eggElement.find('option').each(function () {
        const optionName = $(this).text();
        // Check if the optionValue contains the selectedValue in parentheses
        if (optionName.includes(`(${nestId})`)) {
            $(this).show(); // Show the option
        } else {
            $(this).attr('selected', false)
            $(this).hide(); // Hide the option if it doesn't match
        }
    });
    // Check if there's already a selected option within eggElement
    if (!eggElement.find('option:selected').length) {
        eggElement.find('option').each(function () {
            // Check if the option is visible
            if ($(this).css('display') !== 'none') {
                // Set the first visible option as selected
                $(this).prop("selected", true);
                return false; // Exit the loop after setting the first visible option
            }
        });
    }
}

function loadAdminConfigProducts() {
    const nestElement = loadSelect2('cNestId', true);
    const eggElement = loadSelect2('cEggId', false);
    let selectedValue = nestElement.find('option:selected').val();
    filterEggs(eggElement, selectedValue)
    nestElement.on('change', function () {
        selectedValue = $(this).val();
        filterEggs(eggElement, selectedValue)
    })
}

function disableButtons(state, isStable = false) {
    var startButton = $('#startButton');
    var rebootButton = $('#rebootButton');
    var stopButton = $('#stopButton');
    var killButton = $('#killButton');

    // 停止中會改顯示強制停止按鈕，其他狀態要把停止按鈕顯示回來
    stopButton.show();

    switch (state) {
        case "running":
            $('#ptero-power-message').hide();
            startButton.prop('disabled', true);
            rebootButton.prop('disabled', !isStable);
            stopButton.prop('disabled', !isStable);
            killButton.hide();
            setGameServerStatus();
            break;
        case "offline":
            startButton.prop('disabled', false);
            rebootButton.prop('disabled', true);
            stopButton.prop('disabled', true);
            killButton.hide();
            setGameServerStatus();
            break;
        case "starting":
        case "stopping":
            startButton.prop('disabled', true);
            rebootButton.prop('disabled', true);
            stopButton.prop('disabled', true);
            if (state === "stopping") {
                killButton.show();
                stopButton.hide();
            }
            break;
        default:
            startButton.prop('disabled', true);
            rebootButton.prop('disabled', true);
            stopButton.prop('disabled', true);
            killButton.hide();
            break;
    }
}


// 更新資源用量，limit 為 0 代表不限制
function updateUsage(usage) {
    if (!usage) return;
    const size = mb => mb >= 1024 ? (mb / 1024).toFixed(1) + ' GB' : mb + ' MB';
    const percent = value => value + '%';
    Object.entries({cpu: percent, memory: size, disk: size}).forEach(function ([name, format]) {
        const item = usage[name];
        if (!item) return;
        const ratio = item.limit > 0 ? Math.min(100, item.used / item.limit * 100) : 0;
        $('#usage-' + name + '-text').text(format(item.used) + ' / ' + (item.limit > 0 ? format(item.limit) : pteroSync.lang.unlimited));
        $('#usage-' + name + '-bar').css('width', ratio + '%').toggleClass('bg-danger', ratio >= 90);
    });
}

let pteroSyncBusy = false;

function sendRequest($button, url, type) {
    if (pteroSyncBusy) return;
    pteroSyncBusy = true;

    const originalHtml = $button.html();
    const stabilizationPeriod = type === 'start' ? 1 : 8000;
    const startedAt = Date.now();
    let stateSince = null;
    let offlineSince = null;
    $('#ptero-power-message').hide();
    $button.html('<i class="fas fa-spinner fa-spin"></i>').prop('disabled', true);

    const finish = function (state) {
        pteroSyncBusy = false;
        $button.html(originalHtml).prop('disabled', false);
        if (state) disableButtons(state, true);
    };

    $.post(url, {pterosync_token: pteroSync.token}, function (data) {
        disableButtons(data.state);

        const interval = setInterval(function () {
            $.post(pteroSync.stateUrl, function (data) {
                updateUsage(data.usage);
                const stopped = (type === 'kill' || type === 'stop') && data.state === 'offline';
                let running = false;
                if ((type === 'start' || type === 'restart') && data.state === 'running') {
                    if (!stateSince) stateSince = Date.now();
                    running = Date.now() - stateSince > stabilizationPeriod;
                } else {
                    stateSince = null;
                }
                // 啟動後持續離線，代表程式沒有啟動或已經結束，不必等到逾時。
                // 面板的狀態有 20 秒快取，等待時間要更長，才不會誤判剛啟動的伺服器。
                if ((type === 'start' || type === 'restart') && data.state === 'offline') {
                    if (!offlineSince) offlineSince = Date.now();
                } else {
                    offlineSince = null;
                }
                // 重新啟動的過程本來就會短暫離線，因此改從離線時開始計算。
                const exited = offlineSince !== null && Date.now() - (type === 'start' ? startedAt : offlineSince) > 25000;
                // 超過兩分鐘仍未完成就停止等待，讓客戶可以重新操作，包含強制停止。
                const timeout = Date.now() - startedAt > 120000;
                if (stopped || running || exited || timeout) {
                    clearInterval(interval);
                    finish(data.state);
                    if (exited) $('#ptero-power-message').text(pteroSync.lang.exited).show();
                } else if (data.state === 'stopping' && type !== 'kill') {
                    pteroSyncBusy = false;
                    disableButtons(data.state);
                }
            });
        }, 3000);
    }).fail(function (response) {
        finish(null);
        alert((response.responseJSON && response.responseJSON.message) || pteroSync.lang.failed);
    });
}

function escapeHtml(value) {
    return $('<div>').text(value).html();
}

function setGameServerStatus() {
    if (typeof serverQueryData !== 'undefined') {
        const {game, address} = serverQueryData;

        const apiUrl = `https://api.gamecms.org/game/${game}/${address}`;
        fetch(apiUrl)
            .then(response => {
                if (response.status === 200) {
                    return response.json();
                } else {
                    throw new Error('伺服器離線');
                }
            })
            .then(data => {
                document.getElementById('game-server-status').innerHTML = `
                <ul class="list-group list-group-flush">
                    ${data.server_name !== '' ? `<li class="list-group-item">${pteroSync.lang.serverName}<strong>${escapeHtml(data.server_name)}</strong></li>` : ''}
                    <li class="list-group-item">${pteroSync.lang.status}<span class="text-success"><i class="fas fa-circle"></i> ${pteroSync.lang.online}</span></li>
                    <li class="list-group-item">${pteroSync.lang.players}<strong>${escapeHtml(data.players.online)}/${escapeHtml(data.players.max)}</strong></li>
                </ul>
                `;

            })
            .catch(error => {
                console.log('PteroSync 伺服器狀態錯誤', error);
                document.getElementById('game-server-status').innerHTML = `
                <ul class="list-group list-group-flush">
                    <li class="list-group-item">${pteroSync.lang.status}<span class="text-danger"><i class="fas fa-circle"></i> ${pteroSync.lang.offline}</span></li>
                </ul>
            `;
            });
    }
}

$(document).ready(function () {

    if (typeof pteroSync === 'undefined') return;

    $('.save-action-pterosync').on('click', function (e) {
        e.preventDefault();

        const button = $(this),
            formId = button.data('form-id'),
            form = $('#' + formId),
            originalButtonText = button.html();

        button.prop("disabled", true)
            .html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> ' + originalButtonText);

        // Clear previous errors and success messages
        $('.error-messages, .success-message').removeClass('border-danger').hide();
        form.find('.border-danger').removeClass('border-danger');

        $.ajax({
            url: form.attr('action'),
            type: 'POST',
            data: form.serialize(),
            success: function (response) {
                $('.success-message').html(response.message).fadeIn().delay(5000).fadeOut();
            },
            error: function (response) {
                const json = response.responseJSON;
                if (json.errors) {
                    json.errors.forEach(function (error) {
                        $('#' + error.input).addClass('border-danger')
                            .after('<div class="error-messages text-danger">' + error.message + '</div>');
                    });
                } else {
                    $('.error-message').html(json.message).fadeIn().delay(5000).fadeOut();
                }
            },
            complete: function () {
                button.html(originalButtonText).prop("disabled", false);
            }
        });
    });

    disableButtons(pteroSync.state, true);
    updateUsage(pteroSync.usage);

    // 切換到佈景的「變更密碼」分頁；佈景沒有這個分頁時隱藏按鈕
    const $setPassword = $('#ptero-set-password');
    if (!$('#tabChangepw').length) $setPassword.hide();
    $setPassword.on('click', function (e) {
        const $tab = $('a[href$="#tabChangepw"]').not(this).first();
        if (!$tab.length) return;
        e.preventDefault();
        $tab[0].click();
        setTimeout(function () {
            document.getElementById('tabChangepw').scrollIntoView({block: 'center'});
            $('#tabChangepw input[type="password"]').first().trigger('focus');
        }, 300);
    });

    // 以 Email 驗證碼綁定既有的面板帳號
    const $link = $('#ptero-link');
    // 記住寄送時間，頁面重新整理後仍顯示輸入欄位（驗證碼 15 分鐘內有效）
    const linkKey = 'pterosync-link-' + $link.data('confirm-url');
    const linkStore = function (value) {
        try {
            if (value === undefined) return Number(sessionStorage.getItem(linkKey));
            sessionStorage.setItem(linkKey, value);
        } catch (e) {
            return 0;
        }
    };
    if ($link.length && Date.now() - linkStore() < 15 * 60000) $('#ptero-link-form').show();
    const linkRequest = function ($button, url, data, done) {
        $button.prop('disabled', true);
        const show = (type, text) => $('#ptero-link-message').attr('class', 'mt-3 alert alert-' + type).text(text);
        $.post(url, Object.assign({pterosync_token: pteroSync.token}, data)).done(function (response) {
            show('success', response.message);
            done();
        }).fail(function (response) {
            show('danger', (response.responseJSON && response.responseJSON.message) || pteroSync.lang.failed);
            $button.prop('disabled', false);
        });
    };
    $('#ptero-link-send').on('click', function () {
        const $button = $(this);
        linkRequest($button, $link.data('request-url'), {}, function () {
            linkStore(Date.now());
            $('#ptero-link-form').show();
            $('#ptero-link-code').val('').trigger('focus');
            setTimeout(() => $button.prop('disabled', false), 60000);
        });
    });
    $('#ptero-link-form').on('submit', function (e) {
        e.preventDefault();
        linkRequest($(this).find('button'), $link.data('confirm-url'), {code: $('#ptero-link-code').val()}, function () {
            linkStore(0);
            setTimeout(() => location.reload(), 1500);
        });
    });

    $('.ptero-power').on('click', function () {
        const $button = $(this);
        if (confirm($button.data('confirm'))) {
            sendRequest($button, $button.data('url'), $button.data('action'));
        }
    });

    // 安裝中或還原中時等待完成後重新整理；一般狀態則更新用量。頁面在背景時不查詢。
    const waiting = pteroSync.status === 'installing' || pteroSync.status === 'restoring_backup';
    if (waiting || (pteroSync.status === '' && pteroSync.usage)) {
        setInterval(function () {
            // 客戶正在輸入驗證碼時不重新整理，以免清掉內容
            if (document.hidden || pteroSyncBusy || $('#ptero-link-code').is(':focus') || $('#ptero-link-code').val()) return;
            $.post(pteroSync.stateUrl, function (data) {
                if (data.status !== pteroSync.status) {
                    location.reload();
                } else if (!waiting && !pteroSyncBusy) {
                    updateUsage(data.usage);
                    if (data.state !== pteroSync.state) {
                        pteroSync.state = data.state;
                        disableButtons(data.state, true);
                    }
                }
            });
        }, 15000);
    }

    $(document).on('click', '.copy-text', function () {
        const text = $(this).data('clipboard-text');
        if (!text) alert('缺少要複製的文字')
        navigator.clipboard.writeText(text);

        const changeTextId = $(this).data('id')
        if (!changeTextId) alert('缺少元素編號')
        const newText = $(this).data('new-text')
        if (!newText) alert('缺少提示文字')
        const findElement = $(`#${changeTextId}`)
        if (!findElement.length) alert(`找不到元素：${changeTextId}`)

        let timer = 2000;
        if ($(this).data('timer')) {
            timer = $(this).data('timer');
        }

        if (findElement.is('input')) {
            const originalValue = findElement.val();
            findElement.val(newText);
            setTimeout(function () {
                findElement.val(originalValue);
            }, timer);
        } else {
            const originalContent = findElement.html();
            findElement.html(newText);
            setTimeout(function () {
                findElement.html(originalContent);
            }, timer);
        }
    })
});