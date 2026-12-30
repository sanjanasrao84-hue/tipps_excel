/**
 * https://github.com/mickidum/acc_toolbar
 */
define(["core/templates"], function (Templates) {
    return {
        init: function () {
            eadtraining_track_vlibras_access_button();
            Templates.render('theme_eadtraining/settings/acctoolbar', {})
                .then(function (html, js) {
                    window.micAccessTool = new eadtraining_AccessTool(html);
                    eadtraining_track_toolbar_accessibility();
                })
                .fail(function (ex) {
                    console.error(ex);
                });
        },
        track_vlibras: function () {
            eadtraining_track_vlibras_access_button();
        },
    };
});

function eadtraining_get_accessibility_courseid() {
    if (window.M && M.cfg && M.cfg.courseId) {
        return M.cfg.courseId;
    }

    var body = document.body;
    if (!body || !body.className) {
        return 0;
    }

    var match = body.className.match(/\bcourse-(\d+)\b/);
    return match ? match[1] : 0;
}

function eadtraining_get_accessibility_cmid() {
    var body = document.body;
    if (!body || !body.className) {
        return 0;
    }

    var match = body.className.match(/\bcmid-(\d+)\b/);
    return match ? match[1] : 0;
}

function eadtraining_get_accessibility_active_items_list() {
    var state = window.eadtraining_toolboxAppstate || {};
    var activeItems = [];

    if (state.bodyClassList) {
        for (var bodyClass in state.bodyClassList) {
            if (Object.prototype.hasOwnProperty.call(state.bodyClassList, bodyClass) && state.bodyClassList[bodyClass]) {
                activeItems.push(state.bodyClassList[bodyClass]);
            }
        }
    }

    if (Number(state.fontSize || 1) > 1) {
        activeItems.push('font-size-' + state.fontSize);
    }

    if (state.imagesTitle && activeItems.indexOf('mic-toolbox-content-images') === -1) {
        activeItems.push('mic-toolbox-content-images');
    }

    if (state.keyboardRoot && activeItems.indexOf('mic-toolbox-disable-buttons-keyboard') === -1) {
        activeItems.push('mic-toolbox-disable-buttons-keyboard');
    }

    return activeItems;
}

function eadtraining_get_accessibility_active_items() {
    return eadtraining_get_accessibility_active_items_list().join(', ');
}

function eadtraining_log_accessibility(action, item, status, activeItemsOverride, stateOverride) {
    if (!window.M || !M.cfg || !M.cfg.wwwroot || !M.cfg.sesskey || typeof fetch === 'undefined') {
        return;
    }

    var state = stateOverride || window.eadtraining_toolboxAppstate || {};
    var params = new URLSearchParams();
    params.append('sesskey', M.cfg.sesskey);
    params.append('action', action || '');
    params.append('item', item || '');
    params.append('status', status || '');
    params.append('courseid', eadtraining_get_accessibility_courseid());
    params.append('cmid', eadtraining_get_accessibility_cmid());
    params.append('pageurl', window.location.href);
    params.append('activeitems', typeof activeItemsOverride === 'string' ? activeItemsOverride : eadtraining_get_accessibility_active_items());
    params.append('statejson', JSON.stringify(state));

    fetch(M.cfg.wwwroot + '/theme/eadtraining/accessibility-ajax.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: params.toString()
    }).catch(function () {
        // Logging must never block accessibility features.
    });
}

function eadtraining_track_vlibras_access_button() {
    if (window.eadtrainingVlibraAccessButtonTracked) {
        return;
    }

    window.eadtrainingVlibraAccessButtonTracked = true;
    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!target || !target.closest) {
            return;
        }

        if (target.closest('div[vw-access-button]')) {
            eadtraining_log_accessibility('vlibras_tab_click', 'vw-access-button', 'clicked');
        }
    }, true);
}

function eadtraining_track_toolbar_accessibility() {
    if (window.eadtrainingToolbarAccessibilityTracked) {
        return;
    }

    window.eadtrainingToolbarAccessibilityTracked = true;

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!target || !target.closest) {
            return;
        }

        var toolbarButton = target.closest('#mic-access-tool-box button');
        if (toolbarButton) {
            window.eadtrainingToolbarBeforeItems = eadtraining_get_accessibility_active_items_list();
        }

        var resetButton = target.closest('#mic-toolbox-disable-buttons-reset-all');
        if (resetButton) {
            eadtraining_log_accessibility('toolbar_reset', resetButton.id, 'disabled', '', {
                bodyClassList: {},
                fontSize: 1,
                imagesTitle: false,
                keyboardRoot: false,
                initFontSize: false
            });
        }
    }, true);

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!target || !target.closest) {
            return;
        }

        var openButton = target.closest('#mic-access-tool-general-button, [data-action="theme_eadtraining-accessibility"]');
        if (openButton) {
            eadtraining_log_accessibility('toolbar_open', 'mic-access-tool-general-button', 'opened');
            return;
        }

        var toolbarButton = target.closest('#mic-access-tool-box button');
        if (!toolbarButton || toolbarButton.id === 'mic-access-tool-box-close-button' ||
            toolbarButton.id === 'mic-toolbox-disable-buttons-reset-all') {
            return;
        }

        var itemid = toolbarButton.id;
        var beforeItems = window.eadtrainingToolbarBeforeItems || eadtraining_get_accessibility_active_items_list();

        setTimeout(function () {
            var afterItems = eadtraining_get_accessibility_active_items_list();
            var status = afterItems.indexOf(itemid) === -1 ? 'disabled' : 'enabled';

            if (itemid === 'mic-toolbox-fonts-up' || itemid === 'mic-toolbox-fonts-down') {
                status = Number((window.eadtraining_toolboxAppstate || {}).fontSize || 1) > 1 ? 'enabled' : 'disabled';
            }

            eadtraining_log_accessibility('toolbar_item', itemid, status);

            beforeItems.forEach(function (previousItem) {
                if (previousItem !== itemid && afterItems.indexOf(previousItem) === -1) {
                    eadtraining_log_accessibility('toolbar_item', previousItem, 'disabled');
                }
            });
        }, 0);
    }, false);
}

function eadtraining_AccessTool(html) {
    this.init = {
        link: "",
        contact: "",
        buttonPosition: "right",
    };
    if (this.buildToolBox(html)) {
        this.toolBox = document.getElementById("mic-access-tool-box");
        this.toolBoxOpenButton = document.getElementById("mic-access-tool-general-button");
        this.toolBoxCloseButton = document.getElementById("mic-access-tool-box-close-button");
        this.toolBoxOpenButton.addEventListener("click", this.openBox.bind(this));
        this.toolBoxCloseButton.addEventListener("click", this.closeBox.bind(this));
        this.placeInBar();
        document.addEventListener("keyup", this.openCloseBoxKeyboard.bind(this));
        this.micContrastMonochrome = document.getElementById("mic-toolbox-contrast-monochrome");
        this.micContrastSoft = document.getElementById("mic-toolbox-contrast-soft");
        this.micContrastHard = document.getElementById("mic-toolbox-contrast-hard");
        this.micContrastMonochrome.addEventListener("click", this.contrastChange);
        this.micContrastSoft.addEventListener("click", this.contrastChange);
        this.micContrastHard.addEventListener("click", this.contrastChange);
        this.micDisableButtonsAnimations = document.getElementById("mic-toolbox-disable-buttons-animations");
        this.micDisableButtonsAnimations.addEventListener("click", this.onceButtonChange);
        this.micdyslexic = document.getElementById("mic-dyslexic-buttons");
        this.micdyslexic.addEventListener("click", this.onceButtonChange);
        this.micDisableButtonsKeyboard = document.getElementById("mic-toolbox-disable-buttons-keyboard");
        this.micDisableButtonsKeyboard.addEventListener("click", this.onceButtonChange);
        this.micToolboxFontsUp = document.getElementById("mic-toolbox-fonts-up");
        this.micToolboxFontsDown = document.getElementById("mic-toolbox-fonts-down");
        this.micToolboxFontsSimple = document.getElementById("mic-toolbox-fonts-simple");
        this.micToolboxFontsUp.addEventListener("click", this.fontsChange);
        this.micToolboxFontsDown.addEventListener("click", this.fontsChange);
        this.micToolboxFontsSimple.addEventListener("click", this.onceButtonChange);
        this.micToolboxContentLinks = document.getElementById("mic-toolbox-content-links");
        this.micToolboxContentHeaders = document.getElementById("mic-toolbox-content-headers");
        this.micToolboxContentImages = document.getElementById("mic-toolbox-content-images");
        this.micToolboxContentLinks.addEventListener("click", this.onceButtonChange);
        this.micToolboxContentHeaders.addEventListener("click", this.onceButtonChange);
        this.micToolboxContentImages.addEventListener("click", this.onceButtonChange);
        this.micToolboxCursorWhite = document.getElementById("mic-toolbox-cursor-big-white");
        this.micToolboxCursorBlack = document.getElementById("mic-toolbox-cursor-big-black");
        this.micToolboxZoomUp = document.getElementById("mic-toolbox-zoom-up");
        this.micToolboxCursorWhite.addEventListener("click", this.cursorChange);
        this.micToolboxCursorBlack.addEventListener("click", this.cursorChange);
        this.micToolboxZoomUp.addEventListener("click", this.onceButtonChange);
        this.micToolboxDisableButtonsAll = document.getElementById("mic-toolbox-disable-buttons-reset-all");
        this.micToolboxDisableButtonsAll.addEventListener("click", this.resetApp.bind(this));
    }
    this.initialApp();
}

eadtraining_AccessTool.prototype.initialApp = function () {

    window.eadtraining_toolboxAppstate = JSON.parse(localStorage.getItem('eadtraining_ACCESSTOOL')) || {
        bodyClassList: {},
        fontSize: 1,
        imagesTitle: false,
        keyboardRoot: false,
        initFontSize: false
    };

    // INIT ADDING CLASSES TO BODY
    if (window.eadtraining_toolboxAppstate.bodyClassList) {

        for (var bodyClass in window.eadtraining_toolboxAppstate.bodyClassList) {
            var initBodyClassList = window.eadtraining_toolboxAppstate.bodyClassList[bodyClass];
            var enabledButton = document.getElementById(initBodyClassList);
            if (enabledButton) {
                enabledButton.classList.add('vi-enabled');
            }
            document.body.classList.add(initBodyClassList);
        }
    }

    // FONT SIZE INIT
    if (window.eadtraining_toolboxAppstate.fontSize > 1) {
        this.initFontsChange();
    }

    // SET IMAGES TITLES
    if (window.eadtraining_toolboxAppstate.imagesTitle) {
        this.imagesAddTitles();
    }

    // SET KEBOARD ROOTING
    if (window.eadtraining_toolboxAppstate.keyboardRoot) {
        this.keyboardRootEnable();
    }
    if (this.init.buttonPosition === 'right') {
        var button = document.getElementById('mic-access-tool-general-button');
        if (button) {
            document.getElementById('mic-access-tool-general-button').classList.add('mic-access-tool-general-button-right');
            document.getElementById('mic-access-tool-box').classList.add('mic-access-tool-box-right');
        }
    }
};

eadtraining_AccessTool.prototype.initialApp_iframe = function (iframe) {
    setInterval(function () {
        var appstate = JSON.parse(localStorage.getItem('eadtraining_ACCESSTOOL')) || {
            bodyClassList: false
        };

        iframe.contentDocument.body.classList = [];
        if (appstate.bodyClassList) {
            for (var bodyClass in appstate.bodyClassList) {
                var initBodyClassList = appstate.bodyClassList[bodyClass];
                iframe.contentDocument.body.classList.add(initBodyClassList);
            }
        }
    }, 2000);
};

eadtraining_AccessTool.prototype.buildToolBox = function (html) {
    if (document.querySelector("body.pagelayout-embedded")) {
        return false;
    }

    var i = document.createElement("div");
    i.id = "mic-init-access-tool";
    i.innerHTML = html;
    i.style.display = "none";
    document.body.insertBefore(i, document.body.firstChild);

    return true;
};

// CONTRAST FUNCTION
eadtraining_AccessTool.prototype.contrastChange = function (event) {
    event.preventDefault();

    if (document.body.classList.contains(this.id)) {
        this.classList.remove('vi-enabled');
        document.body.classList.remove(this.id);

        delete window.eadtraining_toolboxAppstate.bodyClassList[this.id];
    } else {
        var buttons = document.querySelectorAll('.mic-contrast-block button');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].classList.remove('vi-enabled');
            document.body.classList.remove(buttons[i].id);

            delete window.eadtraining_toolboxAppstate.bodyClassList[buttons[i].id];
        }
        this.classList.add('vi-enabled');
        document.body.classList.add(this.id);

        window.eadtraining_toolboxAppstate.bodyClassList[this.id] = this.id;
    }
    eadtraining_AccessTool.prototype.updateState();
};

// CURSOR CHANGE
eadtraining_AccessTool.prototype.cursorChange = function (event) {
    event.preventDefault();

    if (document.body.classList.contains(this.id)) {
        this.classList.remove('vi-enabled');
        document.body.classList.remove(this.id);
        delete window.eadtraining_toolboxAppstate.bodyClassList[this.id];
    } else {
        var buttons = document.querySelectorAll('#mic-toolbox-cursor-big-black,#mic-toolbox-cursor-big-white');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].classList.remove('vi-enabled');
            document.body.classList.remove(buttons[i].id);

            delete window.eadtraining_toolboxAppstate.bodyClassList[buttons[i].id];
        }
        this.classList.add('vi-enabled');
        document.body.classList.add(this.id);

        window.eadtraining_toolboxAppstate.bodyClassList[this.id] = this.id;
    }
    eadtraining_AccessTool.prototype.updateState();
};

eadtraining_AccessTool.prototype.onceButtonChange = function (event) {
    event.preventDefault();

    if (this.id === 'mic-toolbox-disable-buttons-keyboard') {
        window.eadtraining_toolboxAppstate.keyboardRoot = !window.eadtraining_toolboxAppstate.keyboardRoot;
        eadtraining_AccessTool.prototype.keyboardRootEnable();
    }

    if (this.id === 'mic-toolbox-content-images') {
        eadtraining_AccessTool.prototype.imagesChange();
    }

    if (document.body.classList.contains(this.id)) {
        this.classList.remove('vi-enabled');
        document.body.classList.remove(this.id);

        delete window.eadtraining_toolboxAppstate.bodyClassList[this.id];
    } else {
        this.classList.add('vi-enabled');
        document.body.classList.add(this.id);

        window.eadtraining_toolboxAppstate.bodyClassList[this.id] = this.id;
    }
    eadtraining_AccessTool.prototype.updateState();
};

eadtraining_AccessTool.prototype.keyboardRootEnable = function () {
    if (window.eadtraining_toolboxAppstate.keyboardRoot) {
        var headers = document.querySelectorAll('h1,h2,h3,h4,h5,h6,p,a,button,input,select,textarea');
        for (var i = 0; i < headers.length; i++) {
            var item = headers[i];
            item.tabIndex = i + 1
        }
    } else {
        window.location.reload();
    }
};

// FONTS CHANGE
eadtraining_AccessTool.prototype.fontsChange = function (event) {
    event.preventDefault();

    // var mainBody = Number(document.body.style.fontSize.split('px')[0]);

    var counter = window.eadtraining_toolboxAppstate.fontSize;

    if (this.id === 'mic-toolbox-fonts-up') {
        if (counter >= 1.6) {
            return
        }
        var items = document.querySelectorAll('body,h1,h2,h3,h4,h5,h6,p,a,button,input,textarea,li,td,th,strong,span,blockquote,div');
        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            var font = window.getComputedStyle(item).getPropertyValue('font-size').split('px');
            var fontSize = Number(font[0]);
            item.style.fontSize = (fontSize * 1.1).toFixed() + 'px';
        }
        counter = (counter * 1.1).toFixed(2);
    }
    if (this.id === 'mic-toolbox-fonts-down') {
        if (counter <= 1) {
            window.eadtraining_toolboxAppstate.fontSize = 1;
            eadtraining_AccessTool.prototype.updateState();
            return;
        }
        var items = document.querySelectorAll('body,h1,h2,h3,h4,h5,h6,p,a,button,input,textarea,li,td,th,strong,span,blockquote,div');
        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            var font = window.getComputedStyle(item).getPropertyValue('font-size').split('px');
            var fontSize = Number(font[0]);
            item.style.fontSize = (fontSize / 1.1).toFixed() + 'px';
        }
        counter = (counter / 1.1).toFixed(2);
    }

    window.eadtraining_toolboxAppstate.fontSize = counter;
    eadtraining_AccessTool.prototype.getFontsChanges(counter);
    eadtraining_AccessTool.prototype.updateState();
};

// INITIAL FONT SIZE
eadtraining_AccessTool.prototype.initFontsChange = function () {
    var items = document.querySelectorAll('body,h1,h2,h3,h4,h5,h6,p,a,button,input,textarea,li,td,th,strong,span,blockquote,div');
    var initFontSize = window.eadtraining_toolboxAppstate.fontSize;
    for (var i = 0; i < items.length; i++) {
        var item = items[i];
        var font = window.getComputedStyle(item).getPropertyValue('font-size');
        item.style.fontSize = font;
        var fs = item.style.fontSize.split('px');
    }
    for (var i = 0; i < items.length; i++) {
        var item = items[i];
        var font = window.getComputedStyle(item).getPropertyValue('font-size').split('px');
        var fs = Number(font[0]);
        item.style.fontSize = (fs * initFontSize).toFixed() + 'px';
    }
    if (initFontSize) {
        this.getFontsChanges(initFontSize);
    }
};

eadtraining_AccessTool.prototype.initFontsChangeFirst = function () {
    var items = document.querySelectorAll('body,h1,h2,h3,h4,h5,h6,p,a,button,input,textarea,li,td,th,strong,span,blockquote,div');
    for (var i = 0; i < items.length; i++) {
        var item = items[i];
        var font = window.getComputedStyle(item).getPropertyValue('font-size');
        item.style.fontSize = font;
        var fs = item.style.fontSize.split('px');
    }
};

eadtraining_AccessTool.prototype.getFontsChanges = function (initFontSize) {
    if (initFontSize > 1) {
        document.getElementById('mic-toolbox-fonts-up').classList.add('vi-font-enabled');
        var initPerc = (Number(initFontSize) * 100 - 100).toFixed();
        var perc = '+' + initPerc + '%';
        document.getElementById('mic-toolbox-fonts-up-enabled').textContent = perc;
    } else {
        document.getElementById('mic-toolbox-fonts-up').classList.remove('vi-font-enabled');
        document.getElementById('mic-toolbox-fonts-up-enabled').textContent = "";
    }
};

// IMAGES CHANGE
eadtraining_AccessTool.prototype.imagesChange = function () {

    if (document.body.classList.contains('mic-toolbox-content-images')) {

        var titles = document.querySelectorAll('.mic-toolbox-images-titles');
        for (var i = 0; i < titles.length; i++) {
            var parent = titles[i].parentElement;
            parent.removeChild(titles[i]);
        }
        window.eadtraining_toolboxAppstate.imagesTitle = false;
    } else {
        this.imagesAddTitles();
        window.eadtraining_toolboxAppstate.imagesTitle = true;
    }
};

eadtraining_AccessTool.prototype.imagesAddTitles = function () {

    var images = document.images;
    for (var i = 0; i < images.length; i++) {
        var img = images[i];
        if (img.alt) {
            var title = document.createElement('span');
            title.className = 'mic-toolbox-images-titles';
            title.textContent = img.alt;
            img.parentNode.insertBefore(title, img);
        } else {
            var title = document.createElement('span');
            title.className = 'mic-toolbox-images-titles';
            title.textContent = M.util.get_string("acctoolbar_image_without_alt", "theme_eadtraining");
            img.parentNode.insertBefore(title, img);
        }
    }
};

eadtraining_AccessTool.prototype.updateState = function () {
    var jsonSting = JSON.stringify(window.eadtraining_toolboxAppstate);
    if (typeof (Storage) !== "undefined") {
        localStorage.setItem('eadtraining_ACCESSTOOL', jsonSting);
    } else {
        console.log('No Storage Found');
    }
};

/**
 * Opens from a round button of its own after the top bar's icons (_navbarux.scss), and on phones from the menu, so
 * nothing floats over the page. Pages without the bar (login, landing page, secure quiz) keep the floating button, small
 * in the bottom left corner.
 */
eadtraining_AccessTool.prototype.placeInBar = function () {
    var bar = document.querySelector('.navbar-icons-only #usernavigation');
    var menu = document.querySelector('#theme_eadtraining-drawers-primary .list-group');
    if (!bar || !menu) {
        this.init.buttonPosition = 'left';
        return;
    }

    var label = this.toolBoxOpenButton.title;
    var open = this.openBox.bind(this);
    var create = function (classes, iconclasses, textclasses) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = classes;
        button.dataset.action = 'theme_eadtraining-accessibility';
        button.setAttribute('aria-controls', 'mic-access-tool-box');
        var icon = document.createElement('i');
        icon.className = 'icon fa fa-universal-access fa-fw ' + iconclasses;
        icon.setAttribute('aria-hidden', 'true');
        var text = document.createElement('span');
        text.className = textclasses;
        text.textContent = label;
        button.append(icon, text);
        button.addEventListener('click', open);
        return button;
    };

    var item = document.createElement('div');
    item.className = 'd-flex align-items-stretch theme-eadtraining-accessibilitylink';
    var button = create('nav-link btn btn-link position-relative icon-no-margin', '', 'sr-only');
    button.title = label + ' (Ctrl+F2)';
    item.appendChild(button);
    bar.appendChild(item);
    menu.appendChild(create('list-group-item list-group-item-action d-flex align-items-center theme-eadtraining-mobileextra',
        'me-2', ''));
    document.getElementById('mic-init-access-tool').classList.add('mic-access-tool-in-bar');
};

eadtraining_AccessTool.prototype.openBox = function (event) {
    this.openedFrom = event ? event.currentTarget : document.activeElement;
    this.toolBox.classList.add('opened-mic-access-tool');
    if (!window.eadtraining_toolboxAppstate.initFontSize || window.eadtraining_toolboxAppstate.fontSize <= 1) {
        this.initFontsChangeFirst();
        window.eadtraining_toolboxAppstate.initFontSize = true;
    }
    this.toolBoxCloseButton.focus();
};

eadtraining_AccessTool.prototype.closeBox = function (event) {
    if (!this.toolBox.classList.contains('opened-mic-access-tool')) {
        return;
    }
    this.toolBox.classList.remove('opened-mic-access-tool');
    if (this.openedFrom) {
        this.openedFrom.focus();
        this.openedFrom = null;
    }
};

eadtraining_AccessTool.prototype.openCloseBoxKeyboard = function (event) {
    if (event.keyCode == 27) {
        this.closeBox();
    }
    if (event.ctrlKey && event.keyCode == 113) {
        this.openBox();
    }
};

eadtraining_AccessTool.prototype.resetApp = function (event) {
    localStorage.removeItem('eadtraining_ACCESSTOOL');
    window.location.reload();
};
