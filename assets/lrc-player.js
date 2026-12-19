(function () {
  'use strict';

  /* ---------- LRC 下载按钮 ---------- */
  function bindDownload(block) {
    var button = block.querySelector('.gf-lrc-download');
    var dataEl = block.querySelector('.gf-lrc-data');
    if (!button || !dataEl || button.dataset.bound) { return; }
    button.dataset.bound = '1';

    button.addEventListener('click', function () {
      var data;
      try {
        data = JSON.parse(dataEl.textContent);
      } catch (error) {
        return;
      }
      var lrc = String(data.lrc || '').trim();
      if (!lrc) { return; }

      var blob = new Blob([lrc], { type: 'text/plain;charset=utf-8' });
      var url = URL.createObjectURL(blob);
      var link = document.createElement('a');
      link.href = url;
      link.download = data.filename || 'lyrics.lrc';
      document.body.appendChild(link);
      link.click();
      setTimeout(function () {
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
      }, 200);

      button.classList.add('gf-lrc-download--done');
      setTimeout(function () {
        button.classList.remove('gf-lrc-download--done');
      }, 1800);
    });
  }

  /* ---------- B站视频音源控制 ---------- */
  function biliPayloads(command) {
    var play = 'play' === command;
    var type = play ? 'play' : 'pause';
    var yfunc = play ? 'playVideo' : 'pauseVideo';
    var eventType = play ? 'set-play' : 'set-pause';
    return [
      { type: type },
      JSON.stringify({ type: type }),
      { action: type },
      JSON.stringify({ action: type }),
      JSON.stringify({ event: 'command', func: yfunc, args: '' }),
      JSON.stringify({ eventType: eventType }),
      'setPlayer-' + JSON.stringify({ type: 'play', value: play })
    ];
  }

  function biliSeekPayloads(time) {
    var t = Math.max(0, parseFloat(time) || 0);
    return [
      { type: 'seek', value: t },
      JSON.stringify({ type: 'seek', value: t }),
      { action: 'seek', value: t },
      JSON.stringify({ action: 'seek', value: t }),
      JSON.stringify({ event: 'command', func: 'seekTo', args: [t, true] }),
      JSON.stringify({ eventType: 'set-current-time', value: { seconds: t } }),
      'setPlayer-' + JSON.stringify({ type: 'seek', value: t })
    ];
  }

  function postBiliMessages(iframe, payloads) {
    if (!iframe || !iframe.contentWindow || !iframe.src || iframe.src.indexOf('player.bilibili.com') === -1) { return; }
    var target = 'https://player.bilibili.com';
    function send() {
      payloads.forEach(function (payload) {
        try {
          iframe.contentWindow.postMessage(payload, target);
        } catch (error) {
          // 忽略 B站播放器未响应某些消息格式。
        }
      });
    }
    send();
    setTimeout(send, 400);
    setTimeout(send, 1200);
    setTimeout(send, 2500);
  }

  function postToBili(iframe, command) {
    postBiliMessages(iframe, biliPayloads(command));
  }

  function bindBiliController(element) {
    if (element._gfBiliMedia) { return element._gfBiliMedia; }

    var iframe = element.querySelector('iframe');
    var frame = element.querySelector('.gf-bili-frame');
    var playButton = element.querySelector('.gf-bili-play');
    var resetButton = element.querySelector('.gf-bili-reset');
    var viewButton = element.querySelector('.gf-bili-view');
    var baseSrc = element.getAttribute('data-base-src') || (iframe ? iframe.src : '');

    var time = 0;
    var paused = true;
    var last = Date.now();
    var timer = null;
    var seekTimer = null;
    var listeners = {};

    var media = { paused: true };

    function emit(type) {
      (listeners[type] || []).forEach(function (handler) { handler(); });
    }

    function targetSrc(autoplay) {
      var src = baseSrc.replace(/([?&]autoplay=)[01]/, '$1' + (autoplay ? '1' : '0'));
      src = src.replace(/([?&]t=)\d+/, '$1' + Math.floor(time));
      if (src.indexOf('t=') === -1) {
        src += (src.indexOf('?') === -1 ? '?' : '&') + 't=' + Math.floor(time);
      }
      src = src.replace(/([?&]gf_r=)[^&]*/, '');
      src += (src.indexOf('?') === -1 ? '?' : '&') + 'gf_r=' + Date.now() + '_' + Math.floor(Math.random() * 1000000);
      return src;
    }

    function reload() {
      if (!frame) { return; }
      var next = document.createElement('iframe');
      next.title = 'B站视频音源';
      next.scrolling = 'no';
      next.setAttribute('frameborder', '0');
      next.setAttribute('allow', 'autoplay; encrypted-media; picture-in-picture; fullscreen');
      next.setAttribute('allowfullscreen', '');
      next.addEventListener('load', function () {
        postBiliMessages(next, biliSeekPayloads(time));
        if (!paused) { postBiliMessages(next, biliPayloads('play')); }
      });
      next.src = targetSrc(!paused);
      if (iframe && iframe.parentNode) {
        iframe.parentNode.replaceChild(next, iframe);
      } else {
        frame.appendChild(next);
      }
      iframe = next;
    }

    Object.defineProperty(media, 'currentTime', {
      get: function () { return time; },
      set: function (value) {
        var next = Math.max(0, parseFloat(value) || 0);
        if (Math.abs(next - time) < 0.05) { return; }
        time = next;
        last = Date.now();
        if (seekTimer) { clearTimeout(seekTimer); }
        seekTimer = setTimeout(function () {
          reload();
        }, 150);
        emit('seeked');
      }
    });

    media.addEventListener = function (type, handler) {
      if (!listeners[type]) { listeners[type] = []; }
      listeners[type].push(handler);
    };

    media.play = function () {
      paused = false;
      media.paused = false;
      last = Date.now();
      if (seekTimer) { clearTimeout(seekTimer); }
      if (playButton) { playButton.textContent = '❚❚ 暂停'; }
      reload();
      postToBili(iframe, 'play');
      if (timer) { clearInterval(timer); }
      timer = setInterval(function () {
        if (paused) { return; }
        var now = Date.now();
        time += (now - last) / 1000;
        last = now;
        emit('timeupdate');
      }, 250);
      emit('play');
      return window.Promise ? Promise.resolve() : null;
    };

    media.pause = function () {
      paused = true;
      media.paused = true;
      if (timer) { clearInterval(timer); timer = null; }
      if (playButton) { playButton.textContent = '▶ 播放'; }
      postToBili(iframe, 'pause');
      emit('pause');
    };

    if (playButton) {
      playButton.addEventListener('click', function () {
        if (paused) { media.play(); } else { media.pause(); }
      });
    }

    if (resetButton) {
      resetButton.addEventListener('click', function () {
        time = 0;
        last = Date.now();
        if (paused) {
          media.play();
        } else {
          reload();
          emit('seeked');
        }
      });
    }

    if (viewButton && frame) {
      viewButton.addEventListener('click', function () {
        frame.hidden = !frame.hidden;
        viewButton.textContent = frame.hidden ? '显示画面' : '隐藏画面';
      });
    }

    element._gfBiliMedia = media;

    if (element.getAttribute('data-auto') === '1') {
      setTimeout(function () {
        if (!element._gfBiliAutoTried) {
          element._gfBiliAutoTried = true;
          media.play();
        }
      }, 350);
    }

    return media;
  }

  /* ---------- 歌词滚动同步 ---------- */
  function bindSync(block) {
    if (block.dataset.syncBound) { return; }
    block.dataset.syncBound = '1';

    var lines = Array.prototype.slice.call(block.querySelectorAll('.gf-lyric-line[data-time]'));
    if (!lines.length) { return; }

    var scope = block.closest('[data-gf-song]') || block.closest('.gf-entry') || document;
    var biliElement = scope.querySelector('[data-gf-bili]');
    var biliMedia = biliElement ? bindBiliController(biliElement) : null;
    var localAudio = scope.querySelector('[data-gf-audio] audio, .gf-audio audio') || scope.querySelector('audio');
    var audio = localAudio || biliMedia || document.querySelector('.gf-audio audio, .gf-entry audio');
    var body = block.querySelector('.gf-lyrics-body');
    var timeButton = block.querySelector('.gf-lyrics-toggle');

    if (timeButton) {
      timeButton.addEventListener('click', function () {
        block.classList.toggle('show-time');
      });
    }

    function activate(index) {
      lines.forEach(function (line, i) {
        line.classList.toggle('active', i === index);
      });
      var current = lines[index];
      if (current && body) {
        var target = current.offsetTop - (body.clientHeight / 2) + (current.offsetHeight / 2);
        body.scrollTop = Math.max(0, target);
      }
    }

    lines.forEach(function (line, index) {
      line.addEventListener('click', function () {
        var time = parseFloat(line.getAttribute('data-time'));
        if (!audio || isNaN(time)) { return; }
        audio.currentTime = time;
        if (audio.paused) {
          var playing = audio.play();
          if (playing && typeof playing.catch === 'function') {
            playing.catch(function () {});
          }
        }
        activate(index);
      });
    });

    if (!audio) { return; }

    function sync() {
      var now = audio.currentTime;
      var index = -1;
      for (var i = 0; i < lines.length; i++) {
        if (parseFloat(lines[i].getAttribute('data-time')) <= now + 0.12) {
          index = i;
        } else {
          break;
        }
      }
      if (index >= 0) { activate(index); }
    }

    audio.addEventListener('timeupdate', sync);
    audio.addEventListener('seeked', sync);
  }

  function init() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-gf-bili]'), bindBiliController);
    Array.prototype.forEach.call(document.querySelectorAll('.gf-lyrics'), function (block) {
      bindDownload(block);
      bindSync(block);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
