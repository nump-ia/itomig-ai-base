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

interface iSpeechToTextEngineInterface
{
	/**
	 * Get name of the engine
	 * @return string
	 */
	public static function GetEngineName(): string;

	/**
	 * Create an instance of the current engine
	 *
	 * @param array $configuration
	 *
	 * @return iSpeechToTextEngineInterface
	 */
	public static function GetEngine(array $configuration): iSpeechToTextEngineInterface;

	/**
	 * Get the LLPhant audio transcriber used to call the STT endpoint
	 * (parallel to iEmbeddingEngineInterface::GetEmbeddingGenerator()).
	 *
	 * @return OpenAIAudio
	 */
	public function GetAudioTranscriber(): OpenAIAudio;

}
