(function () {
    function createEl(tag, className, text) {
        var el = document.createElement(tag);
        if (className) {
            el.className = className;
        }
        if (typeof text === 'string') {
            el.textContent = text;
        }
        return el;
    }

    function messagesSignature(messages) {
        return (messages || []).map(function (item) {
            return item.id + ':' + item.role + ':' + item.content;
        }).join('\n');
    }

    function maxMessageId(messages) {
        var max = 0;
        (messages || []).forEach(function (item) {
            var id = parseInt(item.id, 10) || 0;
            if (id > max) {
                max = id;
            }
        });
        return max;
    }

    window.MessageUtils = {
        createEl: createEl,
        messagesSignature: messagesSignature,
        maxMessageId: maxMessageId
    };
})();
