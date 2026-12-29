<?php
/**
 * OpenRouter Text and Image Generation Model.
 *
 * @package rtcamp/rtcamps-ai-provider-for-openrouter
 *
 * @since 1.2.5
 */

declare( strict_types=1 );

namespace rtCamp\AIProviderForOpenRouter\Models;

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Providers\Models\ImageGeneration\Contracts\ImageGenerationModelInterface;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;

/**
 * Model class used when the same model ID is configured for both text and image generation.
 *
 * Extends the text generation model and implements image generation by delegating
 * to OpenRouterImageGenerationModel with the same configuration and dependencies.
 *
 * @since 1.2.5
 */
class OpenRouterTextAndImageGenerationModel extends OpenRouterTextGenerationModel implements ImageGenerationModelInterface {

	/**
	 * Generates images from a prompt using OpenRouter's image generation model.
	 *
	 * @since 1.2.5
	 *
	 * @param list<Message> $prompt Prompt messages.
	 */
	public function generateImageResult( array $prompt ): GenerativeAiResult {
		$image_model = new OpenRouterImageGenerationModel( $this->metadata(), $this->providerMetadata() );
		$image_model->setConfig( $this->getConfig() );
		$image_model->setHttpTransporter( $this->getHttpTransporter() );
		$image_model->setRequestAuthentication( $this->getRequestAuthentication() );

		$request_options = $this->getRequestOptions();
		if ( null !== $request_options ) {
			$image_model->setRequestOptions( $request_options );
		}

		return $image_model->generateImageResult( $prompt );
	}
}
