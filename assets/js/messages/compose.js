(function (window) {
    'use strict';

    const MU = window.MessageUtils = window.MessageUtils || {};
    const api = MU.api;
    const utils = MU.utils;

    function createComposeController(options) {
        const cfg = options.cfg;
        const dom = options.dom;
        const state = options.getState();
        const setComposeFeedback = options.setComposeFeedback;

        function setComposeBusy(busy) {
            state.composeBusy = busy;
            utils.setDisabled(dom.composeSubmitBtn, busy);
        }

        function runVerify(setBusy, retry) {
            const verifyApi = window.KD && window.KD.CBVerify;
            if (!verifyApi || !verifyApi.isEnabled()) {
                return false;
            }
            setBusy(true);
            verifyApi.open({
                action: cfg.verify.action,
                title: cfg.verify.title,
                description: cfg.verify.description
            }).then(function (payload) {
                if (!payload) {
                    setBusy(false);
                    return;
                }
                retry(payload);
            });
            return true;
        }

        function sendCompose(payload) {
            setComposeBusy(true);
            const formData = new FormData(dom.composeForm);
            formData.append('ajax', '1');
            if (payload) {
                formData.append('verify_payload', JSON.stringify(payload));
            }
            api.requestJson(cfg.endpoints.post, { method: 'POST', body: formData })
                .then(function (data) {
                    if (!data || !data.ok) {
                        setComposeBusy(false);
                        if (data && data.code === 'verify_required' && cfg.verify) {
                            if (!runVerify(setComposeBusy, sendCompose)) {
                                setComposeFeedback('error', '发送过于频繁，请稍后再试。');
                            }
                            return;
                        }
                        setComposeFeedback('error', data && data.msg ? data.msg : '发送失败，请稍后重试。');
                        return;
                    }
                    window.location.href = cfg.pageUrl + '?id=' + encodeURIComponent(data.conversation_id);
                })
                .catch(function () {
                    setComposeBusy(false);
                    setComposeFeedback('error', '网络异常，发送失败。');
                });
        }

        function handleComposeSubmit(event) {
            event.preventDefault();
            if (state.composeBusy) {
                return;
            }
            const subjectValue = dom.composeSubject ? dom.composeSubject.value.trim() : '';
            const contentValue = dom.composeContent ? dom.composeContent.value.trim() : '';
            setComposeFeedback('', '');
            if (!subjectValue) {
                setComposeFeedback('error', '请填写消息主题。');
                if (dom.composeSubject) {
                    dom.composeSubject.focus();
                }
                return;
            }
            if (!contentValue) {
                setComposeFeedback('error', '消息内容不能为空。');
                if (dom.composeContent) {
                    dom.composeContent.focus();
                }
                return;
            }
            sendCompose(null);
        }

        function initCompose() {
            if (dom.composeForm) {
                dom.composeForm.addEventListener('submit', handleComposeSubmit);
            }
        }

        function openCompose() {
            if (dom.composeEl) {
                dom.composeEl.open = true;
                if (typeof dom.composeEl.scrollIntoView === 'function') {
                    dom.composeEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
            if (dom.composeSubject) {
                dom.composeSubject.focus();
            }
        }

        return {
            setComposeBusy: setComposeBusy,
            runVerify: runVerify,
            sendCompose: sendCompose,
            initCompose: initCompose,
            openCompose: openCompose
        };
    }

    MU.compose = {
        createComposeController: createComposeController
    };
})(window);
