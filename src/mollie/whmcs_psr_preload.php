<?php
/**
 * Local fix (Poli Systems, 2026-11-22) - re-apply after updating this module.
 * WHMCS 9.1 ships psr/http-message 1.1 (typed params). This module's bundled
 * vendor/ has 1.0.1 and its Composer autoloader is prepended, so its untyped
 * interfaces shadowed WHMCS's and crashed laminas-diactoros (viewinvoice/cart).
 * Load WHMCS's interfaces first. See github.com/0100Dev/WHMCS-Mollie-Payments/issues/116
 */
foreach (array('MessageInterface', 'StreamInterface', 'UriInterface', 'UploadedFileInterface',
               'RequestInterface', 'ResponseInterface', 'ServerRequestInterface') as $psrInterface) {
    if (!interface_exists('Psr\\Http\\Message\\' . $psrInterface)) {
        $psrFile = __DIR__ . '/../../../vendor/psr/http-message/src/' . $psrInterface . '.php';
        if (is_file($psrFile)) {
            require_once $psrFile;
        }
    }
}
unset($psrInterface, $psrFile);
