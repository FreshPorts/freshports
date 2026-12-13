/*
 * Copyright (c) 2026 Dan Langille
 *
 * Passkeys (WebAuthn) as a second factor, #758.  See include/passkey.php.
 *
 * Each <button data-passkey="create|get"> (written by
 * freshports_PasskeyButton()) runs one ceremony:
 *   1. POST action=<data-passkey-action> to <data-passkey-url>, with the
 *      form's CSRF token if it has one; the answer is JSON options, whose
 *      binary values are base64url strings
 *   2. navigator.credentials.create() or .get() with those options
 *   3. put the result, as JSON with base64url values, in the form's hidden
 *      passkey_response field, then submit the form (data-passkey-submit="1")
 *      or tell the user to press the form's own button
 * The server does every check; this only carries data.
 *
 * Buttons start hidden, and are shown only when the browser has WebAuthn,
 * so without JavaScript or WebAuthn the page still works with codes.
 */
'use strict';

(function () {
	if (!window.PublicKeyCredential || !navigator.credentials) {
		return;
	}

	function fromBase64Url(text) {
		const base64 = text.replace(/-/g, '+').replace(/_/g, '/');
		const binary = atob(base64 + '='.repeat((4 - base64.length % 4) % 4));
		const bytes  = new Uint8Array(binary.length);
		for (let i = 0; i < binary.length; i++) {
			bytes[i] = binary.charCodeAt(i);
		}
		return bytes.buffer;
	}

	function toBase64Url(buffer) {
		const bytes = new Uint8Array(buffer);
		let binary  = '';
		for (let i = 0; i < bytes.length; i++) {
			binary += String.fromCharCode(bytes[i]);
		}
		return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
	}

	// the binary members of the options, from base64url strings to ArrayBuffers
	function decodeOptions(publicKey) {
		publicKey.challenge = fromBase64Url(publicKey.challenge);
		if (publicKey.user) {
			publicKey.user.id = fromBase64Url(publicKey.user.id);
		}
		['excludeCredentials', 'allowCredentials'].forEach(function (list) {
			(publicKey[list] || []).forEach(function (credential) {
				credential.id = fromBase64Url(credential.id);
			});
		});
		return publicKey;
	}

	// the credential, as JSON for include/passkey.php: freshports_PasskeyDecodeResponse()
	function encodeCredential(credential) {
		const response = credential.response;
		const result   = {
			id:       toBase64Url(credential.rawId),
			type:     credential.type,
			response: { clientDataJSON: toBase64Url(response.clientDataJSON) }
		};
		['attestationObject', 'authenticatorData', 'signature'].forEach(function (name) {
			if (response[name]) {
				result.response[name] = toBase64Url(response[name]);
			}
		});
		return JSON.stringify(result);
	}

	function fetchOptions(button) {
		const body  = new URLSearchParams();
		const token = button.form && button.form.querySelector('input[name="fp_token"]');
		body.append('action', button.dataset.passkeyAction);
		if (token) {
			body.append('fp_token', token.value);
		}

		return fetch(button.dataset.passkeyUrl, {
			method:      'POST',
			body:        body,
			credentials: 'same-origin',
			headers:     { 'Accept': 'application/json' }
		}).then(function (answer) {
			return answer.json().then(function (data) {
				if (!answer.ok || !data.publicKey) {
					// the server's message is already translated; show it as it is
					throw { serverMessage: data.error || '' };
				}
				return data.publicKey;
			});
		});
	}

	function run(button) {
		const form   = button.form;
		const status = button.parentNode.querySelector('.passkey-status');
		const field  = form && form.querySelector('input[name="passkey_response"]');
		const create = button.dataset.passkey === 'create';

		function say(text) {
			if (status) {
				status.textContent = text;
			}
		}

		if (!form || !field) {
			return;
		}
		// for adding a passkey, the name must be filled in before the ceremony
		if (create && !form.reportValidity()) {
			return;
		}

		field.value     = '';
		button.disabled = true;
		say(button.dataset.msgWorking);

		fetchOptions(button).then(function (publicKey) {
			publicKey = decodeOptions(publicKey);
			return create ? navigator.credentials.create({ publicKey: publicKey })
			              : navigator.credentials.get({ publicKey: publicKey });
		}).then(function (credential) {
			field.value = encodeCredential(credential);
			if (button.dataset.passkeySubmit === '1') {
				form.submit();
			} else {
				say(button.dataset.msgDone);
				button.disabled = false;
			}
		}).catch(function (error) {
			button.disabled = false;
			if (error && error.name === 'NotAllowedError') {
				say(button.dataset.msgCancelled);
			} else if (error && error.name === 'InvalidStateError') {
				say(button.dataset.msgUnknown);
			} else {
				say((error && error.serverMessage) || button.dataset.msgFailed);
			}
		});
	}

	document.querySelectorAll('button[data-passkey]').forEach(function (button) {
		button.hidden = false;
		button.addEventListener('click', function () {
			run(button);
		});
	});
})();
