<?php
// Initialize the session
require_once "config.php";
checkAuth();

if (eEmpilhador()){
	header("location: tablethome.php");
}

if (eAuditor()){
	header("location: dashboard.php");
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
	<?php include 'header.php'; ?>
	<meta http-equiv="refresh" content="60">
	<style>
		.scrollable-div {
			max-height: 80vh; /* 80% da altura da tela */
			overflow-y: auto;
		}
		.alert-success {
			color: #3c763d;
			background-color: #dff0d8;
			border-color: #d6e9c6;
			margin-top: 10px;
			box-shadow: 0 0 10px rgb(0 0 0 / 30%) !important
		}
		.post-outer {
			/*background: #f5f5f5;*/
			padding: 5px 10px;
			border-bottom: solid 1px var(--borda);
			margin-top: 5px;
			justify-content: space-between;
			width: 100%;
		}
		.post-title {
			font-size: 12px;
			/* background: #a7d4d2;*/
			padding: 2px;
			color: var(--texto);
			margin: 0px;
			/* cursor: move;*/
			}
		.post-desc {
			line-height: 13px !important;
			font-size: 12px;
			padding: 2px;
			margin: 0px;
			/*cursor: move;*/
		}
		.button-container {
			display: flex;
			gap: 5px;
			margin-left: auto;
		}
		.panel-default {
			margin-bottom: 2px;
		}
		.post-data-list {
			max-height: 374px;
			overflow-y: auto;
		}
		.radio-inline {
			font-size: 20px;
			color: #c36928;
		}
		#nprod_list li, #emprod_list li, #carga_list li {
			box-shadow: 0 0 10px rgb(0 0 0 / 30%);
			background: var(--superficie);
			margin-top: 10px;
			border-radius: 4px;
		}
		#nprod_list li.ui-state-highlight, #emprod_list li.ui-state-highlight, #carga_list li.ui-state-highlight {
			padding: 20px;
			background-color: #eaecec;
			border: 1px dotted var(--borda);
			margin-top: 12px;
		}
		.estado-4 {
			background-color:rgb(238, 177, 8);
		}
		.estado-5 {
			background-color:rgb(133, 212, 231);
		}
		.estado-6 {
			background-color:rgb(218, 241, 9);
		}
		.estado-7 {
			background-color:rgb(61, 235, 18);
		}
		/* Estilos para a legenda extremamente compacta */
		.legend {
			margin-top: 10px;
			font-size: 12px;
		}
		.legend-item {
			display: inline-block;
			margin-right: 10px;
			text-align: center;
		}
		.color-box {
			width: 15px;
			height: 15px;
			display: inline-block;
			margin-right: 5px;
		}
		/* Estilo para os botões */
		.btn-sm {
			width: 15px;
			height: 15px;
			border-radius: 50%;
			display: inline-flex;
			align-items: center;
			justify-content: right;
			padding: 0;
			margin-right: 5px;
			border: none;
		}
		/* Estilo para os ícones dentro dos botões */
		.btn-sm .bi {
			font-size: 1rem;
		}
		#btn_cancel {
			background-color: red;
		}
	</style>
</head>
<body>
	<?php include "menu.php"; ?>
	<div class="table table-sm table-borderless">
		<div class="row text-center">
			<div class="col">
				<label><h4>Plano de Cargas</h2></label>
			</div>
			<div class="col">
				<label><h4>Em Produção</h2></label>
			</div>
			<div class="col">
				<label><h4>Cargas Prontas</h2></label>
			</div>
		</div>
		<div class="row">
			<div class="col scrollable-div">
				<?php include "planodenprod.php"; ?>
			</div>
		 	<div class="col scrollable-div">
				<?php include "planoemprod.php"; ?>
			</div>
			<div class="col scrollable-div">
				<?php include "planodecargas.php"; ?>
			</div>
		</div>
	</div>
</body>
</html>