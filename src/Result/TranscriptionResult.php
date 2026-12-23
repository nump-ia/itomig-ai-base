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

namespace Itomig\iTop\Extension\AIBase\Result;

/**
 * Value object returned by SpeechToTextService transcription methods.
 */
class TranscriptionResult
{
	/** The transcribed text. */
	public readonly string $text;

	/** The language detected in the audio, when the endpoint reports one. */
	public readonly ?string $language;

	/** The duration of the audio in seconds, when the endpoint reports one. */
	public readonly ?float $durationInSeconds;

	/**
	 * @param string $text The transcribed text
	 * @param string|null $language The detected language, or null
	 * @param float|null $durationInSeconds The audio duration in seconds, or null
	 */
	public function __construct(string $text, ?string $language = null, ?float $durationInSeconds = null)
	{
		$this->text = $text;
		$this->language = $language;
		$this->durationInSeconds = $durationInSeconds;
	}
}
