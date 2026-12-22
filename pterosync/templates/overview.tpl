<div class="text-center">
    {if $serverStatus == 'installing'}
        <div class="alert alert-info" id="ptero-status">
            <i class="fas fa-spinner fa-spin"></i> {$LANG.STATUS_INSTALLING}
        </div>
    {elseif $serverStatus == 'restoring_backup'}
        <div class="alert alert-info" id="ptero-status">
            <i class="fas fa-spinner fa-spin"></i> {$LANG.STATUS_RESTORING}
        </div>
    {elseif $serverStatus == 'suspended'}
        <div class="alert alert-warning" id="ptero-status">{$LANG.STATUS_SUSPENDED}</div>
    {elseif $serverStatus != ''}
        <div class="alert alert-danger" id="ptero-status">{$LANG.STATUS_INSTALL_FAILED}</div>
    {/if}

    {if $serverStatus != 'suspended'}
        <div class="card mb-4 text-left" id="ptero-login">
            <div class="card-body">
                <h4 class="card-title">{$LANG.LOGIN_TITLE}</h4>
                <p class="mb-2">{$LANG.LOGIN_URL}<a href="{$panelUrl}" target="_blank" rel="noopener">{$panelUrl}</a></p>
                {if $panelUsername != ''}
                    <p class="mb-2">{$LANG.LOGIN_USERNAME}<strong>{$panelUsername}</strong>{if $panelEmail != ''}{$LANG.LOGIN_OR_EMAIL}<strong>{$panelEmail|escape:'html'}</strong>{/if}</p>
                {/if}
                {if $canChangePassword}
                    <p>{$LANG.LOGIN_SET_PASSWORD}</p>
                    <a href="#tabChangepw" class="btn btn-primary" id="ptero-set-password">
                        <i class="fas fa-key"></i> {$LANG.LOGIN_SET_PASSWORD_BUTTON}
                    </a>
                {elseif $canSelfLink}
                    <div id="ptero-link" data-request-url="{$requestLinkUrl}" data-confirm-url="{$confirmLinkUrl}">
                        <p>{$LANG.LINK_INTRO}</p>
                        <p>{$LANG.LINK_SEND_TO}<strong>{$clientEmail|escape:'html'}</strong></p>
                        <button type="button" class="btn btn-primary" id="ptero-link-send">
                            <i class="fas fa-envelope"></i> {$LANG.LINK_SEND_BUTTON}
                        </button>
                        <form id="ptero-link-form" class="mt-3" style="display: none;">
                            <label for="ptero-link-code">{$LANG.LINK_CODE_LABEL}</label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="ptero-link-code" inputmode="numeric"
                                       autocomplete="one-time-code" maxlength="12" required>
                                <div class="input-group-append">
                                    <button type="submit" class="btn btn-success">{$LANG.LINK_CONFIRM_BUTTON}</button>
                                </div>
                            </div>
                        </form>
                        <div id="ptero-link-message" class="mt-3" role="status"></div>
                    </div>
                {elseif $accountState == 'unlinked'}
                    <p class="mb-0">{$LANG.PANEL_ACCOUNT_NOT_LINKED}</p>
                {/if}
            </div>
        </div>
    {/if}

    {if $serverStatus == ''}
        <div id="server-installed">
            <p class="margin-top-bottom">
                <a href="{$serviceUrl}" target="_blank" rel="noopener" class="btn btn-primary">{$LANG.GOTO_PANEL}</a>
            </p>
            <div class="row mt-2 justify-content-center" id="game-server-status">
            </div>
            <div class="row mt-2 mb-5">
                <div class="col">
                    <label for="change-text-id">
                        {$LANG.SERVER_ID}
                    </label>
                    <input
                            class="form-control text-center copy-text"
                            type="text"
                            id="change-text-id"
                            data-id="change-text-id"
                            data-new-text="{$LANG.ID_COPIED}"
                            data-clipboard-text="{$serverId}"
                            value="{$serverId}"
                            readonly>
                </div>
                {if $serverIp != ''}
                <div class="col">
                    <label for="change-text-ip">
                        {$LANG.SERVER_IP}
                    </label>
                    <input
                            class="form-control text-center copy-text"
                            id="change-text-ip"
                            data-id="change-text-ip"
                            data-new-text="{$LANG.IP_COPIED}"
                            data-clipboard-text="{$serverIp}"
                            value="{$serverIp}" readonly>
                </div>
                {/if}
            </div>
            {if $showResourceUsage}
            <div class="mb-5 text-left" id="ptero-usage">
                <h4>{$LANG.USAGE_TITLE}</h4>
                <div class="mt-3">
                    <div class="d-flex justify-content-between">
                        <span>{$LANG.USAGE_CPU}</span>
                        <span id="usage-cpu-text">-</span>
                    </div>
                    <div class="progress">
                        <div id="usage-cpu-bar" class="progress-bar" role="progressbar" style="width: 0"></div>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="d-flex justify-content-between">
                        <span>{$LANG.USAGE_MEMORY}</span>
                        <span id="usage-memory-text">-</span>
                    </div>
                    <div class="progress">
                        <div id="usage-memory-bar" class="progress-bar" role="progressbar" style="width: 0"></div>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="d-flex justify-content-between">
                        <span>{$LANG.USAGE_DISK}</span>
                        <span id="usage-disk-text">-</span>
                    </div>
                    <div class="progress">
                        <div id="usage-disk-bar" class="progress-bar" role="progressbar" style="width: 0"></div>
                    </div>
                </div>
            </div>
            {/if}
            <h2 class="mt-2">{$LANG.QUICK_ACTIONS_PANEL}</h2>
            <button type="button" id="startButton" class="btn btn-success mt-2 ptero-power"
                    data-action="start" data-url="{$startUrl}" data-confirm="{$LANG.SERVER_START_PANEL_CONFIRM_MESSAGE}">
                <i class="fas fa-play"></i> {$LANG.SERVER_START_PANEL}
            </button>
            <button type="button" id="rebootButton" class="btn btn-warning mt-2 ptero-power"
                    data-action="restart" data-url="{$rebootUrl}" data-confirm="{$LANG.SERVER_RESTART_PANEL_CONFIRM_MESSAGE}">
                <i class="fas fa-sync"></i> {$LANG.SERVER_RESTART_PANEL}
            </button>
            <button type="button" id="stopButton" class="btn btn-danger mt-2 ptero-power"
                    data-action="stop" data-url="{$stopUrl}" data-confirm="{$LANG.SERVER_STOP_PANEL_CONFIRM_MESSAGE}">
                <i class="fas fa-stop"></i> {$LANG.SERVER_STOP_PANEL}
            </button>
            <button type="button" id="killButton" class="btn btn-danger mt-2 ptero-power" style="display: none;"
                    data-action="kill" data-url="{$killUrl}" data-confirm="{$LANG.SERVER_KILL_PANEL_CONFIRM_MESSAGE}">
                <i class="fas fa-times"></i> {$LANG.SERVER_KILL_PANEL}
            </button>
            <div id="ptero-power-message" class="alert alert-warning mt-3" role="status" style="display: none;"></div>
            {if $ftpDetails['host'] != ''}
            <button type="button" class="btn btn-info mt-2" data-toggle="modal" data-target="#ftpDetails">
                <i class="fas fa-file-upload"></i>
                {$LANG.FTP_DETAILS}
            </button>
            <!-- The modal -->
            <div class="modal fade" id="ftpDetails" tabindex="-1" role="dialog" aria-labelledby="modalLabel"
                 aria-hidden="true">
                <div class="modal-dialog" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h4 class="modal-title" id="modalLabel">
                                {$LANG.SERVER_FTP_INFORMATION}
                            </h4>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-warning" role="alert">
                                {$LANG.SERVER_FTP_PASSWORD_INFORMATION}
                            </div>
                            <!-- FTP Host + Port -->
                            <div class="mt-2">
                                <label for="ftpHost" class="form-label">
                                    {$LANG.SERVER_FTP_HOST_AND_PORT}
                                </label>
                                <input type="text" class="form-control copy-text"
                                       data-id="ftpHost"
                                       data-new-text="{$LANG.SERVER_FTP_HOST_COPIED}"
                                       data-clipboard-text="{$ftpDetails['host']}"
                                       id="ftpHost"
                                       value="{$ftpDetails['host']}" readonly>
                            </div>
                            <!-- FTP Username -->
                            {if $ftpDetails['username'] != ''}
                            <div class="mt-2">
                                <label for="ftpUsername" class="form-label">
                                    {$LANG.SERVER_FTP_USERNAME}
                                </label>
                                <input type="text" class="form-control copy-text"
                                       data-id="ftpUsername"
                                       data-new-text="{$LANG.SERVER_FTP_USERNAME_COPIED}"
                                       data-clipboard-text="{$ftpDetails['username']}"
                                       id="ftpUsername"
                                       value="{$ftpDetails['username']}" readonly>
                            </div>
                            {/if}
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-danger" data-dismiss="modal">
                                {$LANG.close}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            {/if}
        </div>
    {/if}

    <script>
        const pteroSync = {
            state: "{$currentState}",
            status: "{$serverStatus}",
            stateUrl: "{$getStateUrl}",
            token: "{$pteroToken}",
            usage: {if $showResourceUsage}{$resourceUsageJson nofilter}{else}null{/if},
            lang: {
                failed: "{$LANG.REQUEST_FAILED|escape:'javascript'}",
                exited: "{$LANG.SERVER_EXITED|escape:'javascript'}",
                unlimited: "{$LANG.USAGE_UNLIMITED|escape:'javascript'}",
                serverName: "{$LANG.QUERY_SERVER_NAME|escape:'javascript'}",
                status: "{$LANG.QUERY_STATUS|escape:'javascript'}",
                online: "{$LANG.QUERY_ONLINE|escape:'javascript'}",
                offline: "{$LANG.QUERY_OFFLINE|escape:'javascript'}",
                players: "{$LANG.QUERY_PLAYERS|escape:'javascript'}"
            }
        };
    </script>
    {if $gameQueryData['game'] !== false }
        <script>
            let serverQueryData = {
                "game": "{$gameQueryData['game']}",
                "address": "{$gameQueryData['address']}:{$gameQueryData['port']}"
            }
        </script>
    {/if}
</div>
