<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle;

use Survos\CiceroneBundle\Audio\Mp3Publisher;
use Survos\CiceroneBundle\Check\WhisperCheck;
use Survos\CiceroneBundle\Guide\Cicerone;
use Survos\CiceroneBundle\Take\TakeStore;
use Survos\CiceroneBundle\Translation\LinguaTranslator;
use Survos\CiceroneBundle\Translation\TranslationBook;
use Survos\CiceroneBundle\Translation\Translator;
use Survos\CiceroneBundle\VoiceStudio\VoiceStudioClient;
use Survos\Kit\AbstractUxBundle;
use Survos\Kit\SurvosKitBundle;
use Survos\LinguaBundle\Service\LinguaClient;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\RequiredBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Multilingual audio guides: any tour stop or catalog record gets a Listen button in the visitor's language,
 * translated through lingua (lecto) and voiced by the same character on VoiceStudio.
 */
#[RequiredBundle(SurvosKitBundle::class)]
// Symfony\Component\HttpKernel\Bundle\Bundle <-- Flex auto-registration marker (see Survos\Kit\AbstractSurvosBundle)
final class SurvosCiceroneBundle extends AbstractUxBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('voicestudio_url')->defaultValue('%env(default::VOICESTUDIO_URL)%')->info('VoiceStudio base URL, e.g. http://127.0.0.1:3921 (the GPU broker on the Omen, through its tunnel; :3920 is VoiceStudio direct).')->end()
                ->scalarNode('voicestudio_api_key')->defaultValue('%env(default::VOICESTUDIO_API_KEY)%')->info('Bearer key, for a VoiceStudio that asks for one. Set in .env.local only.')->end()
                ->floatNode('timeout')->defaultValue(300)->end()
                ->scalarNode('takes_dir')->defaultValue('%kernel.project_dir%/public/guide')->info('Where takes and translations are kept, one directory per set and language.')->end()
                ->scalarNode('public_prefix')->defaultValue('/guide')->info('Public URL of takes_dir; null when the takes are not served.')->end()
                ->scalarNode('lingua_engine')->defaultValue('lecto')->info('The lingua engine that translates.')->end()
                ->floatNode('whisper_threshold')->defaultValue(0.15)->info('Highest word error rate a take may have and pass.')->end()
                ->scalarNode('whisper_model')->defaultValue('whisper-1')->end()
            ->end();
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        parent::loadExtension($config, $container, $builder);
        $services = $container->services();

        $services->set(VoiceStudioClient::class)
            ->arg('$http', service('http_client'))
            ->arg('$baseUrl', $config['voicestudio_url'] ?: 'http://127.0.0.1:3921')
            ->arg('$apiKey', $config['voicestudio_api_key'])
            ->arg('$timeout', $config['timeout'])
            ->public();
        $services->set(TakeStore::class)->args([$config['takes_dir'], $config['public_prefix']])->public();
        $services->set(TranslationBook::class)->args([$config['takes_dir']])->public();
        $services->set(Mp3Publisher::class);
        $services->set(WhisperCheck::class)->args([service(VoiceStudioClient::class), $config['whisper_threshold'], $config['whisper_model']]);

        $cicerone = $services->set(Cicerone::class)->autowire()->public();
        // Translation goes through lingua (survos/lingua-bundle) with its lecto engine. Without lingua-bundle,
        // Cicerone still voices the source language and any translation already in the book.
        if (class_exists(LinguaClient::class)) {
            $services->set(LinguaTranslator::class)->args([service(LinguaClient::class), $config['lingua_engine']]);
            $services->alias(Translator::class, LinguaTranslator::class);
            $cicerone->arg('$translator', service(Translator::class));
        } else {
            $cicerone->arg('$translator', null);
        }
    }
}
