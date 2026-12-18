<?php
/**
 * OpenRouter Embedding Generation Model.
 *
 * @package rtcamp/rtcamps-ai-provider-for-openrouter
 *
 * @since 1.3.0
 */

declare( strict_types=1 );

namespace rtCamp\AIProviderForOpenRouter\Models;

use rtCamp\AIProviderForOpenRouter\Provider\OpenRouterProvider;
use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModel;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Http\Util\ResponseUtil;
use WordPress\AiClient\Providers\Models\EmbeddingGeneration\Contracts\EmbeddingGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Embedding;
use WordPress\AiClient\Results\DTO\EmbeddingResult;
use WordPress\AiClient\Results\DTO\TokenUsage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class for an OpenRouter embedding generation model using the Embeddings API.
 *
 * @since 1.3.0
 *
 * @phpstan-type EmbeddingData array{embedding?: list<float|int>, index?: int}
 * @phpstan-type UsageData array{prompt_tokens?: int, total_tokens?: int}
 * @phpstan-type ErrorData array{message?: string, code?: int|string}
 * @phpstan-type ResponseData array{id?: string, data?: list<EmbeddingData>, usage?: UsageData, error?: ErrorData|string}
 */
class OpenRouterEmbeddingGenerationModel extends AbstractApiBasedModel implements EmbeddingGenerationModelInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.3.0
	 *
	 * @param list<MessagePart> $inputs The inputs to embed, one embedding generated per input.
	 * @return EmbeddingResult Result containing one embedding per input, in input order.
	 */
	public function generateEmbeddingResult( array $inputs ): EmbeddingResult {
		$params = $this->prepareGenerateEmbeddingsParams( $inputs );

		$headers = [
			'Content-Type' => 'application/json',
		];

		if ( function_exists( 'home_url' ) ) {
			$headers['HTTP-Referer'] = home_url();
		}

		if ( function_exists( 'get_bloginfo' ) ) {
			$headers['X-Title'] = get_bloginfo( 'name' );
		}

		$request = new Request(
			HttpMethodEnum::POST(),
			OpenRouterProvider::url( 'embeddings' ),
			$headers,
			$params,
			$this->getRequestOptions()
		);

		$request  = $this->getRequestAuthentication()->authenticateRequest( $request );
		$response = $this->getHttpTransporter()->send( $request );

		$this->throwIfNotSuccessful( $response );

		return $this->parseResponseToEmbeddingResult( $response );
	}

	/**
	 * Prepares the given inputs and model configuration into API request parameters.
	 *
	 * @since 1.3.0
	 *
	 * @param list<MessagePart> $inputs The inputs to generate embeddings for.
	 * @return array<string, mixed> The parameters for the API request.
	 * @throws \WordPress\AiClient\Common\Exception\InvalidArgumentException When inputs or custom options are invalid.
	 */
	protected function prepareGenerateEmbeddingsParams( array $inputs ): array {
		if ( array_values( $inputs ) !== $inputs ) {
			throw new InvalidArgumentException( 'Embedding input must be provided as a list of message parts.' );
		}

		if ( empty( $inputs ) ) {
			throw new InvalidArgumentException( 'The API requires at least one prompt.' );
		}

		$texts = [];
		foreach ( $inputs as $index => $part ) {
			if ( ! $part->getType()->isText() ) {
				throw new InvalidArgumentException(
					sprintf( 'OpenRouter embedding input at index %d must be a text part.', (int) $index )
				);
			}

			$text = $part->getText();
			if ( null === $text || '' === trim( $text ) ) {
				throw new InvalidArgumentException(
					sprintf( 'OpenRouter embedding input at index %d must contain non-empty text.', (int) $index )
				);
			}

			$texts[] = $text;
		}

		$params = [
			'model' => $this->metadata()->getId(),
			'input' => $texts,
		];

		$dimensions = $this->getConfig()->getDimensions();
		if ( null !== $dimensions ) {
			$params['dimensions'] = $dimensions;
		}

		foreach ( $this->getConfig()->getCustomOptions() as $key => $value ) {
			if ( isset( $params[ $key ] ) ) {
				throw new InvalidArgumentException(
					sprintf(
						'The custom option "%s" conflicts with an existing parameter.',
						$key
					)
				);
			}
			$params[ $key ] = $value;
		}

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the request parameters sent to OpenRouter's embeddings endpoint.
			 *
			 * @since 1.3.0
			 *
			 * @param array<string, mixed> $params Request parameters for OpenRouter embeddings.
			 */
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook is prefixed with the full plugin slug.
			$params = (array) apply_filters( 'rtcamps_ai_provider_for_openrouter_embedding_generation_params', $params );
		}

		return $params;
	}

	/**
	 * Checks the HTTP response and throws on API or model-level errors.
	 *
	 * @since 1.3.0
	 *
	 * @param Response $response The HTTP response to check.
	 * @throws \WordPress\AiClient\Providers\Http\Exception\ResponseException On error.
	 */
	protected function throwIfNotSuccessful( Response $response ): void {
		ResponseUtil::throwIfNotSuccessful( $response );

		// OpenRouter may return HTTP 200 with {"error":{...}} on model-level failures.
		/** @var ResponseData|null $data */
		$data = $response->getData();
		if ( is_array( $data ) && isset( $data['error'] ) ) {
			$message = ( is_array( $data['error'] ) && isset( $data['error']['message'] ) )
				? (string) $data['error']['message']
				: 'OpenRouter API error.';
			throw ResponseException::fromInvalidData(
				$this->providerMetadata()->getName(),
				'error',
				$message
			);
		}
	}

	/**
	 * Parses the response from the API endpoint to an embedding result.
	 *
	 * @since 1.3.0
	 *
	 * @param Response $response The response from the API endpoint.
	 * @return EmbeddingResult The parsed embedding result.
	 * @throws \WordPress\AiClient\Providers\Http\Exception\ResponseException When response data is missing or invalid.
	 */
	protected function parseResponseToEmbeddingResult( Response $response ): EmbeddingResult {
		/** @var ResponseData|null $response_data */
		$response_data = $response->getData();

		if ( ! is_array( $response_data ) || ! isset( $response_data['data'] ) || empty( $response_data['data'] ) ) {
			throw ResponseException::fromMissingData( $this->providerMetadata()->getName(), 'data' );
		}

		if ( ! is_array( $response_data['data'] ) || array_values( $response_data['data'] ) !== $response_data['data'] ) {
			throw ResponseException::fromInvalidData(
				$this->providerMetadata()->getName(),
				'data',
				'The value must be an indexed array.'
			);
		}

		$embeddings = [];
		foreach ( $response_data['data'] as $index => $embedding_data ) {
			if (
				! isset( $embedding_data['embedding'] ) ||
				! is_array( $embedding_data['embedding'] )
			) {
				throw ResponseException::fromInvalidData(
					$this->providerMetadata()->getName(),
					"data[{$index}].embedding",
					'The value must be an embedding vector.'
				);
			}

			$vector       = $embedding_data['embedding'];
			$embeddings[] = new Embedding(
				$vector,
				count( $vector )
			);
		}

		$usage       = isset( $response_data['usage'] ) && is_array( $response_data['usage'] ) ? $response_data['usage'] : [];
		$prompt      = isset( $usage['prompt_tokens'] ) ? (int) $usage['prompt_tokens'] : 0;
		$total       = isset( $usage['total_tokens'] ) ? (int) $usage['total_tokens'] : $prompt;
		$token_usage = new TokenUsage( $prompt, 0, $total );

		$additional_data = $response_data;
		unset( $additional_data['id'], $additional_data['data'], $additional_data['usage'] );

		return new EmbeddingResult(
			isset( $response_data['id'] ) && is_string( $response_data['id'] ) ? $response_data['id'] : '',
			$embeddings,
			count( $embeddings[0]->getValues() ),
			$token_usage,
			$this->providerMetadata(),
			$this->metadata(),
			$additional_data
		);
	}
}
