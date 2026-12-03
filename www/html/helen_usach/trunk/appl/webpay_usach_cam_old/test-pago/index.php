<?php
require 'vendor/autoload.php';

use segic\cps\components\php\BasePagoWidget;

$pago = new BasePagoWidget();
$pago->init('https://webpay-server-test.usach.cl/api');

$pago->type = BasePagoWidget::TIPO_WEBPAY;
$pago->storeId = '3'; // StoreID : Numero de tienda del servidor de pago SEGIC
$pago->fieldId = "total"; // FieldID : ID del campo con el monto del pago.
$pago->formType = '_self'; // FormType : frame : integrado a la pagina corriente en una iframe | _blank : nueva pagina para el pago | _self : adentro de la misma pagina
$pago->size = 'small'; // Tamaño del botón : small | large
?>
<html>
    <head>
        <meta charset="UTF-8">
        <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.3.1/jquery.min.js"></script>
        <title></title>
    </head>
    <body style="text-align: center;">
        <div style="width:800px; margin:0 auto;margin-top: 30px;">
            PAGO WEB SEGIC
            <br />
            <br />
            <form>
                <input type="text" name="total" id="total" value="1000">
            </form>
            <br />
            <?= $pago->generateButton(); ?>
        </div>
    </body>
    <script>
        jQuery(function ($) {
            <?= $pago->javascriptForm(); ?>
            <?= $pago->javascriptClickButton(); ?>
        });
    </script>
</html>
