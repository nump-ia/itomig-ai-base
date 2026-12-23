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

use LLPhant\Audio\OpenAIAudio;
use LLPhant\OpenAIConfig;

class OpenAISpeechToTextEngine extends GenericSpeechToTextEngine implements iSpeechToTextEngineInterface
{
	public const DEFAULT_MODEL = 'whisper-1';

	/**
	 * @inheritDoc
	 */
	public static function GetEngineName(): string
	{
		return 'OpenAI';
	}

	/**
	 * @inheritDoc
	 */
	public static function GetEngine(array $configuration): iSpeechToTextEngineInterface
	{
		return new self(
			$configuration['url'] ?? '',
			$configuration['api_key'] ?? '',
			$configuration['model'] ?? self::DEFAULT_MODEL,
			self::ReadModelOptions($configuration),
			isset($configuration['timeout']) ? (float) $configuration['timeout'] : null,
		);
	}

	/**
	 * @inheritDoc
	 */
	public function GetAudioTranscriber(): OpenAIAudio
	{
		$oConfig = new OpenAIConfig();
		$oConfig->apiKey = $this->sApiKey;
		if (!empty($this->sUrl)) {
			$oConfig->url = $this->sUrl;
		}
		$oConfig->model = $this->sModel;
		// Passed through verbatim into the transcription request parameters
		// (language, prompt, temperature, ...), see #86/#41 for the chat equivalent.
		$oConfig->modelOptions = $this->aModelOptions;
		if ($this->fTimeout !== null) {
			$oConfig->timeout = $this->fTimeout;
		}

		return new OpenAIAudio($oConfig);
	}
}
