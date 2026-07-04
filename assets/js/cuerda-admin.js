/*
    https://cuerda.org
*/
function pushHideButton_ftp_password() {
	var txtPass = document.getElementById('cuerda_ynf_ftp_password');
	var btnEye = document.getElementById('buttonEye_ftp_password');
	if (txtPass.type === 'text') {
		txtPass.type = 'password';
		btnEye.className = 'dashicons dashicons-visibility';
	} else {
		txtPass.type = 'text';
		btnEye.className = 'dashicons dashicons-hidden';
	}
}
function pushHideButton_ldap_pass() {
	var txtPass = document.getElementById('cuerda_ynf_ldap_pass');
	var btnEye = document.getElementById('buttonEye_ldap_pass');
	if (txtPass.type === 'text') {
		txtPass.type = 'password';
		btnEye.className = 'dashicons dashicons-visibility';
	} else {
		txtPass.type = 'text';
		btnEye.className = 'dashicons dashicons-hidden';
	}
}
