<?php

/**
 * @package     CWM.Plugin
 * @subpackage  Content.Cwmlatest
 *
 * @copyright   (C) Christian Web Ministries. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Cwm\Plugin\Content\Cwmlatest\Extension\Cwmlatest;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    /**
     * Registers the service provider with a DI container.
     *
     * @param   Container  $container  The DI container.
     *
     * @return  void
     *
     * @since   1.0.0
     */
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            function (Container $container) {
                $plugin = new Cwmlatest(
                    (array) PluginHelper::getPlugin('content', 'cwmlatest')
                );

                $plugin->setApplication(Factory::getApplication());

                // The database is the plugin's only dependency and the whole
                // reason it exists: ARS lives in these same tables.
                $plugin->setDatabase($container->get(DatabaseInterface::class));

                return $plugin;
            }
        );
    }
};
