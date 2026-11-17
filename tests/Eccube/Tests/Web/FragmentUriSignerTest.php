<?php

namespace Eccube\Tests\Web;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\UriSigner;

/**
 * /_fragment の URI 署名鍵のテスト.
 */
class FragmentUriSignerTest extends AbstractWebTestCase
{
    /**
     * Silex の既定の署名鍵を返す.
     */
    protected function getSilexDefaultSecret()
    {
        $ref = new \ReflectionClass('Silex\Provider\HttpFragmentServiceProvider');

        return md5(dirname($ref->getFileName()));
    }

    protected function getFragmentUri()
    {
        return 'http://localhost/_fragment?_path='.rawurlencode('_controller='.rawurlencode('\Eccube\Controller\HelpController::about'));
    }

    public function testSecretIsNotSilexDefault()
    {
        $this->assertNotEquals($this->getSilexDefaultSecret(), $this->app['uri_signer.secret']);
    }

    public function testSecretIsRandomWhenAuthMagicIsEmpty()
    {
        $method = new \ReflectionMethod($this->app, 'getUriSignerSecret');
        $method->setAccessible(true);

        // Application はテスト間で共有されるため, 検証後に必ず元へ戻す
        $config = $this->app['config'];
        $emptyConfig = $config;
        $emptyConfig['auth_magic'] = '';
        $this->app['config'] = $emptyConfig;
        try {
            $secret1 = $method->invoke($this->app);
            $secret2 = $method->invoke($this->app);
        } catch (\Exception $e) {
            $this->app['config'] = $config;
            throw $e;
        }
        $this->app['config'] = $config;

        $this->assertSame(64, strlen($secret1));
        $this->assertNotEquals($this->getSilexDefaultSecret(), $secret1);
        $this->assertNotEquals($secret1, $secret2);
    }

    public function testFragmentWithoutSignatureIsDenied()
    {
        $this->assertFragmentDenied($this->getFragmentUri());
    }

    public function testFragmentSignedWithSilexDefaultSecretIsDenied()
    {
        $signer = new UriSigner($this->getSilexDefaultSecret());

        $this->assertFragmentDenied($signer->sign($this->getFragmentUri()));
    }

    protected function assertFragmentDenied($uri)
    {
        try {
            $this->client->request('GET', $uri);
        } catch (AccessDeniedHttpException $e) {
            $this->assertTrue(true);

            return;
        }

        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }
}
