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
        list($secret1, $secret2) = $this->getSecretsWithConfig(array('auth_magic' => ''));

        $this->assertRandomSecret($secret1, $secret2);
    }

    /**
     * config.yml に auth_magic が無いと, config.yml.dist のプレースホルダがそのまま残る.
     */
    public function testSecretIsRandomWhenAuthMagicIsPlaceholder()
    {
        list($secret1, $secret2) = $this->getSecretsWithConfig(array('auth_magic' => '${AUTH_MAGIC}'));

        $this->assertRandomSecret($secret1, $secret2);
        $this->assertNotEquals(hash_hmac('sha256', 'uri_signer.secret', '${AUTH_MAGIC}'), $secret1);
    }

    public function testSecretIsDerivedFromAuthMagic()
    {
        list($secret1, $secret2) = $this->getSecretsWithConfig(array('auth_magic' => 'test_auth_magic'));

        $this->assertSame(hash_hmac('sha256', 'uri_signer.secret', 'test_auth_magic'), $secret1);
        $this->assertSame($secret1, $secret2);
    }

    public function testUriSignerSecretTakesPrecedenceOverAuthMagic()
    {
        list($secret1, $secret2) = $this->getSecretsWithConfig(array(
            'auth_magic' => 'test_auth_magic',
            'uri_signer_secret' => 'test_uri_signer_secret',
        ));

        $this->assertSame('test_uri_signer_secret', $secret1);
        $this->assertSame($secret1, $secret2);
    }

    public function testEmptyUriSignerSecretFallsBackToAuthMagic()
    {
        foreach (array('', '${URI_SIGNER_SECRET}', null) as $value) {
            list($secret) = $this->getSecretsWithConfig(array(
                'auth_magic' => 'test_auth_magic',
                'uri_signer_secret' => $value,
            ));

            $this->assertSame(hash_hmac('sha256', 'uri_signer.secret', 'test_auth_magic'), $secret);
        }
    }

    /**
     * アプリケーションの鍵で署名したフラグメントは受け付ける.
     * render_esi / render_hinclude は署名と検証に同じ鍵を使う.
     */
    public function testFragmentSignedWithAppSecretIsAccepted()
    {
        $this->client->request('GET', $this->app['uri_signer']->sign($this->getFragmentUri()));

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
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

    /**
     * 設定値を一時的に差し替えて, 署名鍵を 2 回取得する.
     *
     * @param array $overrides
     * @return array
     */
    protected function getSecretsWithConfig(array $overrides)
    {
        $method = new \ReflectionMethod($this->app, 'getUriSignerSecret');
        $method->setAccessible(true);

        // Application はテスト間で共有されるため, 検証後に必ず元へ戻す
        $config = $this->app['config'];
        $this->app['config'] = array_merge($config, $overrides);
        try {
            $secrets = array($method->invoke($this->app), $method->invoke($this->app));
        } catch (\Exception $e) {
            $this->app['config'] = $config;
            throw $e;
        }
        $this->app['config'] = $config;

        return $secrets;
    }

    protected function assertRandomSecret($secret1, $secret2)
    {
        $this->assertSame(64, strlen($secret1));
        $this->assertNotEquals($this->getSilexDefaultSecret(), $secret1);
        $this->assertNotEquals($secret1, $secret2);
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
