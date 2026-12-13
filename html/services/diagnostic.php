<!DOCTYPE html>
<html lang="fr">
<head>
	<meta charset="UTF-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Diagnostic</title>
	<style>
		body{
			background: #111;
			color: #FFF;
			font-family: arial;
			margin: 0;
		}
		h1{margin-left: 64px;}
		h2{
			background: #09c;
			padding: 8px 64px;
		}
		body>div{
			margin-left: 64px;
			display: flex;
			align-items: baseline;
			gap: 8px;
			max-width: 1080px;

		}
		body>div>span{
			width: 24px;
		}
		.wrong{
			margin-top: 8px;
			margin-bottom: 8px;
		}
		.stop{
			font-weight: bold;
			margin-top: 32px;
		}
		a{
			padding: 4px 8px;
			background: #909;
			color: #FFF;
			border-radius: 4px;
			text-decoration: none;
		}
		b{
			color: #909;
		}
		.spaceUnder{
			margin-bottom: 16px;
		}
	</style>
</head>
<body>
	<h1>Diagnostic de la passerelle</h1>
	<h2>Configuration du serveur</h2>
	<?php
		$path = realpath($_SERVER['DOCUMENT_ROOT'] . '/..');
	
	/******************/
	/* Version de PHP */
	/******************/
		$PHP_MIN = '8.2.0';
		if (version_compare(PHP_VERSION, $PHP_MIN, '>=')) {
			echo '<div><span>✔️</span> La version de PHP (' . PHP_VERSION . ') est compatible avec la passerelle (minimum requis : ' . $PHP_MIN . ').</div>';
		} else {
			echo '<div class=wrong><span>❌</span> Veuillez mettre à jour votre version de PHP (' . PHP_VERSION . ' installée), le minimum requis est ' . $PHP_MIN . '</div>';
		}

	/******************/
	/* Extensions PHP */
	/******************/	
		if(extension_loaded('CURL')){
			echo '<div><span>✔️</span> L\'extension CURL est bien chargée.</div>';
		} else {
			echo '<div class=wrong><span>❌</span> Veuillez installer l\'extension php-curl.</div>';
		}
		if(extension_loaded('OpenSSL')){
			echo '<div><span>✔️</span> L\'extension OpenSSL est bien chargée.</div>';
		} else {
			echo '<div class=wrong><span>❌</span> Veuillez installer l\'extension OpenSSL.</div>';
		}
		if(extension_loaded('dom')){
			echo '<div><span>✔️</span> L\'extension DOM est bien chargée.</div>';
		} else {
			echo '<div class=wrong><span>❌</span> Veuillez installer l\'extension DOM php-xml.</div>';
		}
		if(extension_loaded('mbstring')){
			echo '<div><span>✔️</span> L\'extension mbstring est bien chargée.</div>';
		} else {
			echo '<div class=wrong><span>❌</span> Veuillez installer l\'extension mbstring php-mbstring.</div>';
		}
		if(extension_loaded('ldap')){
			echo '<div><span>✔️</span> L\'extension LDAP est bien chargée.</div>';
		} else {
			echo '<div class=wrong><span>❌</span> [OPTIONNEL] L\'extension LDAP n\'est pas installée.<br>Cette extension est nécessaire si vous avez besoin des fonctionnalités liées au LDAP.<br>Le LDAP peut s\'avérer nécessaire si le CAS renvoie autre chose que le numéro d\'étudiant et pour automatiser la distinction entre les étudiants et les enseignants.</div>';
		}
		if($_SERVER['HTTPS']){
			echo '<div><span>✔️</span> Votre serveur est bien configuré avec SSL / TLS.</div>';
		} else {
			echo '<div class=wrong><span>❌</span> Votre serveur n\'a pas de SSL / TLS configuré, dans certains cas, ça peut poser des problèmes, comme par exemple pour l\'utilisation du CAS.</div>';
		}

	/**************************/
	/* Configuration du vhost */
	/**************************/
		if(file_exists("$path/includes/default_config.php")){
			include_once "$path/includes/default_config.php";
			echo '<div><span>✔️</span> La racine du site est bien configurée.</div>';
		} else {
			echo '<div class=wrong><span>❌</span> La racine du site n\'est pas configurée correctement : elle doit pointer vers le répertoire html.<br> Veuillez configurer le fichier httpd-vhosts.conf (si vous utilisez Apache).</div>';

			die('<div class=stop>Arrêt des tests ...<br>Suite après la configuration du serveur.</div>');
		}		
	?>

	<h2>CAS</h2>
	<?php
	/********************/
	/* CAS */
	/********************/
		$cas_host = '';
		if(file_exists("$path/config/cas_config.php")){
			include_once "$path/config/cas_config.php";

			$hostUrl = rawurlencode('https://' . $_SERVER['HTTP_HOST'] . '/');

			echo '<div><span>💭</span> Vérifiez que c\'est bien le CAS de votre université <a href="https://' . htmlspecialchars($cas_host, ENT_QUOTES) . '">' . htmlspecialchars($cas_host, ENT_QUOTES) . '</a></div>';
			echo '<div class=spaceUnder><span></span> ==> Si ce n\'est pas le cas, changez la configuration de cas_config.php</div>';
			
			echo '<div><span>💭</span> Vérifiez que votre serveur a bien l\'autorisation de se connecter au CAS : <a href="doAuth.php?href=' . $hostUrl . '">Authentification</a></div>';
			echo '<div class=spaceUnder><span></span> ==> Si ce n\'est pas le cas, demandez l\'autorisation à votre service informatique.</div>';
			echo '<a href="diagnostic2.php?-no-sw">La suite sur la deuxième page.</a>';
		} else {
			echo '<div class=wrong><span>❌</span> Le fichier config/cas_config.php est manquant : le CAS ne peut pas être utilisé sans configuration.</div>';
			echo '<a href="diagnostic2.php?-no-sw">La suite sur la deuxième page.</a>';
		}
	?>
</body>
</html>
