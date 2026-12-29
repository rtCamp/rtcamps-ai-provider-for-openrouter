<?php
/**
 * OpenRouter Model Metadata Directory.
 *
 * @package rtcamp/rtcamps-ai-provider-for-openrouter
 *
 * @since 1.0.0
 */

declare( strict_types=1 );

namespace rtCamp\AIProviderForOpenRouter\Metadata;

use rtCamp\AIProviderForOpenRouter\Settings\OpenRouterSettings;
use WordPress\AiClient\Files\Enums\FileTypeEnum;
use WordPress\AiClient\Files\Enums\MediaOrientationEnum;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModelMetadataDirectory;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\EmbeddingGeneration\Contracts\EmbeddingGenerationModelInterface;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;

/**
 * Class for the OpenRouter model metadata directory.
 *
 * Returns only the models selected in plugin settings (text + image + speech + embedding) as
 * metadata entries used by the AI client for capability matching.
 *
 * @since 1.0.0
 */
class OpenRouterModelMetadataDirectory extends AbstractApiBasedModelMetadataDirectory {

	/**
	 * Returns model metadata map for selected settings models only.
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected function sendListModelsRequest(): array {
		$models_map = [];

		$text_model_id = trim( OpenRouterSettings::get_selected_model() );
		if ( '' !== $text_model_id ) {
			$models_map[ $text_model_id ] = $this->createTextModelMetadata( $text_model_id );
		}

		$image_model_id = trim( OpenRouterSettings::get_selected_image_model() );
		if ( '' !== $image_model_id ) {
			if ( isset( $models_map[ $image_model_id ] ) ) {
				$models_map[ $image_model_id ] = $this->createCombinedModelMetadata( $image_model_id );
			} else {
				$models_map[ $image_model_id ] = $this->createImageModelMetadata( $image_model_id );
			}
		}

		$tts_model_id = trim( OpenRouterSettings::get_selected_tts_model() );
		if ( '' !== $tts_model_id ) {
			if ( isset( $models_map[ $tts_model_id ] ) ) {
				$models_map[ $tts_model_id ] = $this->createCombinedTtsModelMetadata( $models_map[ $tts_model_id ], $tts_model_id );
			} else {
				$models_map[ $tts_model_id ] = $this->createTtsModelMetadata( $tts_model_id );
			}
		}

		if ( interface_exists( EmbeddingGenerationModelInterface::class ) ) {
			$embedding_model_id = trim( OpenRouterSettings::get_selected_embedding_model() );
			if ( '' !== $embedding_model_id ) {
				if ( isset( $models_map[ $embedding_model_id ] ) ) {
					$models_map[ $embedding_model_id ] = $this->createCombinedEmbeddingModelMetadata( $models_map[ $embedding_model_id ], $embedding_model_id );
				} else {
					$models_map[ $embedding_model_id ] = $this->createEmbeddingModelMetadata( $embedding_model_id );
				}
			}
		}

		ksort( $models_map );

		return $models_map;
	}

	/**
	 * Creates metadata for the selected text model.
	 *
	 * @since 1.0.0
	 * @since 1.2.5 Only advertises functionDeclarations() when tools is supported; adds webSearch, conditionally advertises topK/logprobs/topLogprobs, and detects inputModalities per model.
	 *
	 * @param string $model_id The model identifier.
	 */
	private function createTextModelMetadata( string $model_id ): ModelMetadata {
		$options = [
			new SupportedOption( OptionEnum::systemInstruction() ),
			new SupportedOption( OptionEnum::candidateCount() ),
			new SupportedOption( OptionEnum::maxTokens() ),
			new SupportedOption( OptionEnum::temperature() ),
			new SupportedOption( OptionEnum::topP() ),
			new SupportedOption( OptionEnum::stopSequences() ),
			new SupportedOption( OptionEnum::frequencyPenalty() ),
			new SupportedOption( OptionEnum::presencePenalty() ),
			new SupportedOption( OptionEnum::outputMimeType(), [ 'text/plain', 'application/json' ] ),
			new SupportedOption( OptionEnum::outputSchema() ),
		];

		if ( OpenRouterSettings::model_supports_tools( $model_id ) ) {
			$options[] = new SupportedOption( OptionEnum::functionDeclarations() );
		}

		$options[] = new SupportedOption( OptionEnum::webSearch() );
		$options[] = new SupportedOption( OptionEnum::customOptions() );
		$options[] = new SupportedOption( OptionEnum::outputModalities(), [ [ ModalityEnum::text() ] ] );
		$options[] = new SupportedOption( OptionEnum::inputModalities(), $this->buildTextInputModalities( $model_id ) );

		if ( OpenRouterSettings::model_supports_parameter( $model_id, 'top_k' ) ) {
			$options[] = new SupportedOption( OptionEnum::topK() );
		}

		if ( OpenRouterSettings::model_supports_parameter( $model_id, 'logprobs' ) ) {
			$options[] = new SupportedOption( OptionEnum::logprobs() );
		}

		if ( OpenRouterSettings::model_supports_parameter( $model_id, 'top_logprobs' ) ) {
			$options[] = new SupportedOption( OptionEnum::topLogprobs() );
		}

		return new ModelMetadata(
			$model_id,
			$model_id,
			[
				CapabilityEnum::textGeneration(),
				CapabilityEnum::chatHistory(),
			],
			$options
		);
	}

	/**
	 * Builds supported input modality combinations for a text model.
	 *
	 * Intersects OpenRouter's architecture.input_modalities with the modalities
	 * supported by this plugin. Falls back to [text] and [text, image] when the
	 * model is missing from the catalog or metadata cannot be fetched.
	 *
	 * @since 1.2.5
	 *
	 * @param string $model_id The model identifier.
	 * @return list<list<ModalityEnum>>
	 */
	private function buildTextInputModalities( string $model_id ): array {
		$reported = OpenRouterSettings::get_text_model_input_modalities( $model_id );
		if ( null === $reported ) {
			return [
				[ ModalityEnum::text() ],
				[ ModalityEnum::text(), ModalityEnum::image() ],
			];
		}

		$supported_map = [
			'image' => ModalityEnum::image(),
			'audio' => ModalityEnum::audio(),
			'file'  => ModalityEnum::document(),
			'video' => ModalityEnum::video(),
		];

		$combinations = [ [ ModalityEnum::text() ] ];
		$extras       = [];

		foreach ( $supported_map as $openrouter_key => $modality ) {
			if ( in_array( $openrouter_key, $reported, true ) ) {
				$combinations[] = [ ModalityEnum::text(), $modality ];
				$extras[]       = $modality;
			}
		}

		if ( count( $extras ) > 1 ) {
			$combinations[] = array_merge( [ ModalityEnum::text() ], $extras );
		}

		return $combinations;
	}

	/**
	 * Creates metadata for the selected image model.
	 *
	 * @since 1.0.0
	 * @since 1.2.5 Adds image input modality when the model supports image-to-image.
	 *
	 * @param string $model_id The model identifier.
	 */
	private function createImageModelMetadata( string $model_id ): ModelMetadata {
		$input_modalities = array( array( ModalityEnum::text() ) );
		if ( OpenRouterSettings::image_model_supports_image_input( $model_id ) ) {
			$input_modalities[] = array( ModalityEnum::text(), ModalityEnum::image() );
		}

		return new ModelMetadata(
			$model_id,
			$model_id,
			[
				CapabilityEnum::imageGeneration(),
			],
			[
				new SupportedOption( OptionEnum::inputModalities(), $input_modalities ),
				new SupportedOption( OptionEnum::outputModalities(), array( array( ModalityEnum::image() ) ) ),
				new SupportedOption( OptionEnum::candidateCount() ),
				new SupportedOption( OptionEnum::outputMimeType(), array( 'image/png', 'image/jpeg', 'image/webp' ) ),
				new SupportedOption( OptionEnum::outputFileType(), array( FileTypeEnum::inline() ) ),
				new SupportedOption(
					OptionEnum::outputMediaOrientation(),
					array( MediaOrientationEnum::square(), MediaOrientationEnum::landscape(), MediaOrientationEnum::portrait() )
				),
				new SupportedOption(
					OptionEnum::outputMediaAspectRatio(),
					array( '1:1', '3:2', '2:3', '4:3', '3:4', '4:5', '5:4', '16:9', '9:16' )
				),
				new SupportedOption( OptionEnum::customOptions() ),
			]
		);
	}

	/**
	 * Creates metadata for a model selected as both text and image model.
	 *
	 * @since 1.0.0
	 * @since 1.2.5 Merges image model options with text model options.
	 *
	 * @param string $model_id The model identifier.
	 */
	private function createCombinedModelMetadata( string $model_id ): ModelMetadata {
		$text_meta  = $this->createTextModelMetadata( $model_id );
		$image_meta = $this->createImageModelMetadata( $model_id );

		$capabilities = $text_meta->getSupportedCapabilities();
		foreach ( $image_meta->getSupportedCapabilities() as $capability ) {
			if ( ! in_array( $capability, $capabilities, true ) ) {
				$capabilities[] = $capability;
			}
		}

		$options = $text_meta->getSupportedOptions();
		foreach ( $image_meta->getSupportedOptions() as $image_opt ) {
			$matched_index = null;
			foreach ( $options as $index => $existing_opt ) {
				if ( $existing_opt->getName()->is( $image_opt->getName() ) ) {
					$matched_index = $index;
					break;
				}
			}

			if ( null === $matched_index ) {
				$options[] = $image_opt;
			} else {
				$options[ $matched_index ] = $this->merge_supported_option( $options[ $matched_index ], $image_opt );
			}
		}

		return new ModelMetadata(
			$model_id,
			$model_id,
			$capabilities,
			array_values( $options )
		);
	}

	/**
	 * Merges two SupportedOption instances with the same option name.
	 *
	 * @since 1.2.5
	 *
	 * @param SupportedOption $existing Existing supported option.
	 * @param SupportedOption $incoming Incoming supported option to merge.
	 */
	private function merge_supported_option( SupportedOption $existing, SupportedOption $incoming ): SupportedOption {
		$existing_values = $existing->getSupportedValues();
		$incoming_values = $incoming->getSupportedValues();

		if ( null === $existing_values || null === $incoming_values ) {
			return new SupportedOption( $existing->getName() );
		}

		$merged = $existing_values;
		foreach ( $incoming_values as $value ) {
			if ( ! $existing->isSupportedValue( $value ) ) {
				$merged[] = $value;
			}
		}

		return new SupportedOption( $existing->getName(), array_values( $merged ) );
	}

	/**
	 * Creates metadata for the selected text-to-speech model.
	 *
	 * @since 1.2.0
	 *
	 * @param string $model_id The model identifier.
	 * @return ModelMetadata The model metadata.
	 */
	private function createTtsModelMetadata( string $model_id ): ModelMetadata {
		$voices = $this->get_supported_voices_for_model( $model_id );

		$options = [
			new SupportedOption( OptionEnum::inputModalities(), [ [ ModalityEnum::text() ] ] ),
			new SupportedOption( OptionEnum::outputModalities(), [ [ ModalityEnum::audio() ] ] ),
			new SupportedOption(
				OptionEnum::outputMimeType(),
				[
					'audio/mpeg',
					'audio/ogg',
					'audio/wav',
					'audio/flac',
					'audio/aac',
				]
			),
			new SupportedOption( OptionEnum::outputFileType(), [ FileTypeEnum::inline() ] ),
			new SupportedOption( OptionEnum::customOptions() ),
		];

		if ( ! empty( $voices ) ) {
			$options[] = new SupportedOption( OptionEnum::outputSpeechVoice(), $voices );
		} else {
			$options[] = new SupportedOption( OptionEnum::outputSpeechVoice() );
		}

		return new ModelMetadata(
			$model_id,
			$model_id,
			[
				CapabilityEnum::textToSpeechConversion(),
			],
			$options
		);
	}

	/**
	 * Returns supported voices for a TTS model ID from cached models list.
	 *
	 * @since 1.2.0
	 *
	 * @param string $model_id The model ID.
	 * @return list<string> List of supported voice IDs.
	 */
	private function get_supported_voices_for_model( string $model_id ): array {
		$cached_models = OpenRouterSettings::get_cached_tts_models();
		foreach ( $cached_models as $model ) {
			if ( isset( $model['id'] ) && $model['id'] === $model_id ) {
				if ( isset( $model['supported_voices'] ) && is_array( $model['supported_voices'] ) ) {
					return array_values(
						array_filter(
							array_map( 'strval', $model['supported_voices'] ),
							static function ( string $v ): bool {
								return '' !== trim( $v );
							}
						)
					);
				}
				break;
			}
		}

		return [];
	}

	/**
	 * Adds text-to-speech capabilities and options to existing model metadata.
	 *
	 * @since 1.2.0
	 *
	 * @param ModelMetadata $existing Existing model metadata.
	 * @param string        $model_id The model identifier.
	 * @return ModelMetadata Merged model metadata.
	 */
	private function createCombinedTtsModelMetadata( ModelMetadata $existing, string $model_id ): ModelMetadata {
		$capabilities   = $existing->getSupportedCapabilities();
		$capabilities[] = CapabilityEnum::textToSpeechConversion();

		$options  = $existing->getSupportedOptions();
		$tts_meta = $this->createTtsModelMetadata( $model_id );
		foreach ( $tts_meta->getSupportedOptions() as $tts_opt ) {
			$found = false;
			foreach ( $options as $opt ) {
				if ( $opt->getName()->is( $tts_opt->getName() ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				$options[] = $tts_opt;
			}
		}

		return new ModelMetadata(
			$model_id,
			$model_id,
			$capabilities,
			$options
		);
	}

	/**
	 * Creates metadata for the selected embedding model.
	 *
	 * @since 1.2.5
	 *
	 * @param string $model_id The model identifier.
	 * @return ModelMetadata The model metadata.
	 */
	private function createEmbeddingModelMetadata( string $model_id ): ModelMetadata {
		$options = [
			new SupportedOption( OptionEnum::inputModalities(), [ [ ModalityEnum::text() ] ] ),
			new SupportedOption( OptionEnum::customOptions() ),
		];

		if ( method_exists( OptionEnum::class, 'dimensions' ) ) {
			$options[] = new SupportedOption( OptionEnum::dimensions() );
		}

		return new ModelMetadata(
			$model_id,
			$model_id,
			[
				CapabilityEnum::embeddingGeneration(),
			],
			$options
		);
	}

	/**
	 * Adds embedding generation capabilities and options to existing model metadata.
	 *
	 * @since 1.2.5
	 *
	 * @param ModelMetadata $existing Existing model metadata.
	 * @param string        $model_id The model identifier.
	 * @return ModelMetadata Merged model metadata.
	 */
	private function createCombinedEmbeddingModelMetadata( ModelMetadata $existing, string $model_id ): ModelMetadata {
		$capabilities   = $existing->getSupportedCapabilities();
		$capabilities[] = CapabilityEnum::embeddingGeneration();

		$options        = $existing->getSupportedOptions();
		$embedding_meta = $this->createEmbeddingModelMetadata( $model_id );
		foreach ( $embedding_meta->getSupportedOptions() as $embedding_opt ) {
			$found = false;
			foreach ( $options as $opt ) {
				if ( $opt->getName()->is( $embedding_opt->getName() ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				$options[] = $embedding_opt;
			}
		}

		return new ModelMetadata(
			$model_id,
			$model_id,
			$capabilities,
			$options
		);
	}
}
