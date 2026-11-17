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

    public function testSecretIsDerivedFromAuthMagic()
    {
        $expected = hash_hmac('sha256', 'uri_signer.secret', $this->app['config']['auth_magic']);
        $this->assertEquals($expected, $this->app['uri_signer.secret']);
        $this->assertNotEquals($this->app['config']['auth_magic'], $this->app['uri_signer.secret']);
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
