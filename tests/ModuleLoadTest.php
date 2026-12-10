<?php

class ModuleLoadTest extends MollieTestCase
{
    public function testBundlesOnlyMollieAndCaBundle()
    {
        $vendor = ROOTDIR . '/modules/gateways/mollie/vendor';
        $packages = array_map(function ($dir) use ($vendor) {
            return substr($dir, strlen($vendor) + 1);
        }, glob($vendor . '/*/*', GLOB_ONLYDIR));

        sort($packages);
        $this->assertSame(['composer/ca-bundle', 'mollie/mollie-api-php'], $packages);
    }

    /**
     * WHMCS 9.1 fatals here when the module's autoloader serves an older psr/http-message (GitHub #116).
     */
    public function testWhmcsLibrariesStillLoadAfterTheModule()
    {
        if (!is_dir(ROOTDIR . '/vendor/laminas/laminas-diactoros')) {
            $this->markTestSkipped('This WHMCS does not ship laminas-diactoros');
        }

        $this->assertTrue(class_exists('Laminas\\Diactoros\\Uri'));
        $uri = new \ReflectionClass('Psr\\Http\\Message\\UriInterface');
        $this->assertStringStartsWith(ROOTDIR . '/vendor/', $uri->getFileName());
    }

    public function gatewayFiles()
    {
        $cases = [];
        foreach (glob(ROOTDIR . '/modules/gateways/mollie*_devapp.php') as $file) {
            $cases[basename($file, '.php')] = [basename($file, '.php')];
        }

        return $cases;
    }

    /**
     * @dataProvider gatewayFiles
     */
    public function testEveryGatewayRendersALabelledPayButton($gateway)
    {
        require_once ROOTDIR . '/modules/gateways/' . $gateway . '.php';

        $config = call_user_func($gateway . '_config');
        $this->assertStringStartsWith('Mollie', $config['FriendlyName']['Value']);

        $html = call_user_func($gateway . '_link', $this->linkParams('mollieideal_devapp'));

        $this->assertSame(1, preg_match('/<input type="submit" name="start" value="[^"]+"/', $html));
    }

    public function testButtonUsesTheClientLanguage()
    {
        $html = mollieideal_devapp_link($this->linkParams('mollieideal_devapp', ['language' => 'dutch']));

        $this->assertStringContainsString('value="Betaal met iDeal"', $html);
    }
}
