(() => {
  const uid = document.currentScript.dataset.tokenUid;
  if (window.BroadcastChannel && uid) {
    const channel = new window.BroadcastChannel('pxa-social-login-' + uid);
    channel.postMessage('saved');
    channel.close();
    window.close();
  }
})();
