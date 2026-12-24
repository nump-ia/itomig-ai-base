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

namespace Itomig\iTop\Extension\AIBase\Service;

use IssueLog;
use Itomig\iTop\Extension\AIBase\Engine\SpeechToText\iSpeechToTextEngineInterface;
use Itomig\iTop\Extension\AIBase\Exception\AIAuthException;
use Itomig\iTop\Extension\AIBase\Exception\AINetworkException;
use Itomig\iTop\Extension\AIBase\Exception\AIRateLimitException;
use Itomig\iTop\Extension\AIBase\Helper\AIBaseHelper;
use Itomig\iTop\Extension\AIBase\Result\TranscriptionResult;
use LLPhant\Audio\OpenAIAudio;
use OpenAI\Exceptions\ErrorException;
use OpenAI\Exceptions\RateLimitException;
use OpenAI\Exceptions\TransporterException;

/**
 * Thin wrapper around an iSpeechToTextEngineInterface engine's audio transcriber,
 * the speech-to-text counterpart of EmbeddingService.
 *
 * Guardrails: transcription results are NOT screened here. Callers that want
 * guardrail checks on a transcript apply them on their side, like for any other
 * content they receive from an AI feature.
 */
class SpeechToTextService
{
	private OpenAIAudio $oAudioTranscriber;

	public function __construct(iSpeechToTextEngineInterface $engine)
	{
		$this->oAudioTranscriber = $engine->GetAudioTranscriber();
	}

	/**
	 * Transcribes an existing audio file (e.g. an iTop attachment).
	 *
	 * @param string $sFilePath Path to the audio file.
	 *
	 * @return TranscriptionResult
	 * @throws \InvalidArgumentException If the file does not exist.
	 * @throws AIAuthException|AIRateLimitException|AINetworkException On endpoint errors.
	 */
	public function TranscribeAudioFile(string $sFilePath): TranscriptionResult
	{
		if (!is_file($sFilePath)) {
			throw new \InvalidArgumentException("Audio file not found: '{$sFilePath}'.");
		}

		IssueLog::Debug(__METHOD__.": Transcribing audio file '{$sFilePath}'.", AIBaseHelper::MODULE_CODE);

		return $this->TranscribePath($sFilePath);
	}

	/**
	 * Transcribes audio content received as raw binary data (e.g. a browser
	 * MediaRecorder upload read from the request body).
	 *
	 * @param string $sBinaryContent The raw audio bytes.
	 * @param string $sFileExtension The audio file extension without dot, e.g. 'webm', 'mp3', 'wav', 'm4a', 'ogg'.
	 *
	 * @return TranscriptionResult
	 * @throws \InvalidArgumentException If the content is empty or the extension is invalid.
	 * @throws AIAuthException|AIRateLimitException|AINetworkException On endpoint errors.
	 */
	public function TranscribeAudioContent(string $sBinaryContent, string $sFileExtension): TranscriptionResult
	{
		return $this->TranscribeAudioContentBase64(base64_encode($sBinaryContent), $sFileExtension);
	}

	/**
	 * Transcribes audio content received base64-encoded (e.g. from a browser
	 * upload sent as JSON). See TranscribeAudioContent() for the details.
	 *
	 * @param string $sBase64Content The base64-encoded audio bytes.
	 * @param string $sFileExtension The audio file extension without dot, e.g. 'webm', 'mp3', 'wav', 'm4a', 'ogg'.
	 *
	 * @return TranscriptionResult
	 * @throws \InvalidArgumentException If the content is empty, not valid base64, or the extension is invalid.
	 * @throws AIAuthException|AIRateLimitException|AINetworkException On endpoint errors.
	 */
	public function TranscribeAudioContentBase64(string $sBase64Content, string $sFileExtension): TranscriptionResult
	{
		$sBinaryContent = base64_decode($sBase64Content, true);
		if ($sBinaryContent === false) {
			throw new \InvalidArgumentException('Invalid base64 audio content.');
		}
		if ($sBinaryContent === '') {
			throw new \InvalidArgumentException('Audio content is empty.');
		}

		$sExtension = self::NormalizeFileExtension($sFileExtension);

		// The STT endpoint expects a multipart upload, and the HTTP layer derives
		// the uploaded file name (and with it the content type) from the file path.
		// Binary content is therefore buffered through a short-lived temp file with
		// a proper extension; it is deleted immediately after the call, in success
		// and failure alike. Nothing is persisted.
		$sBasePath = tempnam(sys_get_temp_dir(), 'aibasestt_');
		if ($sBasePath === false) {
			throw new \RuntimeException('Unable to create a temporary file for the audio content.');
		}
		$sTmpFile = $sBasePath.'.'.$sExtension;
		if (!rename($sBasePath, $sTmpFile)) {
			@unlink($sBasePath);
			throw new \RuntimeException('Unable to prepare the temporary audio file.');
		}
		if (file_put_contents($sTmpFile, $sBinaryContent) === false) {
			@unlink($sTmpFile);
			throw new \RuntimeException('Unable to write the audio content to the temporary file.');
		}

		try {
			IssueLog::Debug(__METHOD__.": Transcribing audio content ({$sExtension}, ".strlen($sBinaryContent)." bytes).", AIBaseHelper::MODULE_CODE);

			return $this->TranscribePath($sTmpFile);
		} finally {
			@unlink($sTmpFile);
		}
	}

	/**
	 * Calls the transcriber on a file path and maps errors onto the extension's
	 * typed exception family, mirroring GenericAIEngine::classifyHttpException().
	 *
	 * @param string $sFilePath Path to an existing audio file.
	 *
	 * @return TranscriptionResult
	 * @throws AIAuthException|AIRateLimitException|AINetworkException
	 */
	protected function TranscribePath(string $sFilePath): TranscriptionResult
	{
		try {
			$oTranscription = $this->oAudioTranscriber->transcribe($sFilePath);
		} catch (RateLimitException $e) {
			throw new AIRateLimitException($e->getMessage(), $e->response->getStatusCode(), $e);
		} catch (ErrorException $e) {
			$iCode = $e->getStatusCode();
			if ($iCode === 401 || $iCode === 403) {
				throw new AIAuthException($e->getMessage(), $iCode, $e);
			}

			throw new AINetworkException($e->getMessage(), $iCode, $e);
		} catch (TransporterException $e) {
			throw new AINetworkException('AI engine unreachable: '.$e->getMessage(), 0, $e);
		} catch (\Throwable $e) {
			throw new AINetworkException('Unexpected AI engine error: '.$e->getMessage(), 0, $e);
		}

		IssueLog::Debug(__METHOD__.': Transcription finished.', AIBaseHelper::MODULE_CODE, ['language' => $oTranscription->language, 'duration' => $oTranscription->durationInSeconds]);

		return new TranscriptionResult(
			$oTranscription->text,
			$oTranscription->language,
			$oTranscription->durationInSeconds
		);
	}

	/**
	 * Normalizes an audio file extension (without dot). The extension determines
	 * the content type of the multipart upload, so it must be a plain alphanumeric
	 * suffix of the actual audio container (e.g. 'webm' for a MediaRecorder recording).
	 *
	 * @param string $sFileExtension
	 *
	 * @return string
	 * @throws \InvalidArgumentException
	 */
	protected static function NormalizeFileExtension(string $sFileExtension): string
	{
		$sExtension = strtolower(trim($sFileExtension, " \t\r\n."));
		if ($sExtension === '' || preg_match('/^[a-z0-9]{1,10}$/', $sExtension) !== 1) {
			throw new \InvalidArgumentException("Invalid audio file extension: '{$sFileExtension}'. Expected e.g. 'webm', 'mp3', 'wav', 'm4a' or 'ogg'.");
		}

		return $sExtension;
	}
}
