<?php
/*
 * @copyright Copyright (C) 2026 ITOMIG GmbH
 * @license http://opensource.org/licenses/AGPL-3.0
 * @author David Gümbel <david.guembel@itomig.de>
 *
 * This file is part of iTop.
 *
 * iTop is free software; you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * iTop is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with iTop. If not, see <http://www.gnu.org/licenses/>
 */

namespace Itomig\iTop\Extension\AIBase\Engine\SpeechToText;

use Itomig\iTop\Extension\AIBase\Exception\AIConfigurationException;
use LLPhant\Audio\OpenAIAudio;

abstract class GenericSpeechToTextEngine implements iSpeechToTextEngineInterface
{
	protected string $sUrl;
	protected string $sApiKey;
	protected string $sModel;

	/**
	 * Provider-level model options (e.g. language, prompt, temperature), keyed by
	 * the provider's own parameter names and passed through verbatim to the
	 * transcription request (mirrors the chat engines' model_options handling, #86/#41).
	 *
	 * @var array<string, mixed>
	 */
	protected array $aModelOptions;

	protected ?float $fTimeout;

	public function __construct(string $sUrl, string $sApiKey, string $sModel = 'whisper-1', array $aModelOptions = [], ?float $fTimeout = null)
	{
		$this->sUrl = $sUrl;
		$this->sApiKey = $sApiKey;
		$this->sModel = $sModel;
		$this->aModelOptions = $aModelOptions;
		$this->fTimeout = $fTimeout;
	}

	abstract public function GetAudioTranscriber(): OpenAIAudio;

	/**
	 * Reads and validates the 'model_options' entry of the configuration array.
	 *
	 * The options are NOT validated against a list of known parameters on
	 * purpose (same rationale as the chat engines, #86): providers keep adding
	 * parameters, and silently dropping an unknown key would hide configuration
	 * errors from the operator. Only the container itself is checked; a
	 * non-array value is a configuration mistake and must fail loudly.
	 *
	 * @param array $configuration The configuration array passed to GetEngine().
	 *
	 * @return array The model options, an empty array when unset.
	 * @throws AIConfigurationException
	 */
	protected static function ReadModelOptions(array $configuration): array
	{
		$aModelOptions = $configuration['model_options'] ?? [];

		if (!is_array($aModelOptions)) {
			throw new AIConfigurationException(
				'Speech-to-text engine configuration: model_options must be an array of provider parameter names and values, e.g. array(\'language\' => \'de\').'
			);
		}

		return $aModelOptions;
	}

}
