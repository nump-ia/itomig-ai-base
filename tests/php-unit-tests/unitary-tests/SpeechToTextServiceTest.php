<?php
/**
 * @license     http://opensource.org/licenses/AGPL-3.0
 * @author      David Gümbel <david.guembel@itomig.de>
 */

namespace Itomig\iTop\AiBase\Test;

use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use GuzzleHttp\Psr7\Response;
use Itomig\iTop\Extension\AIBase\Engine\SpeechToText\iSpeechToTextEngineInterface;
use Itomig\iTop\Extension\AIBase\Exception\AIAuthException;
use Itomig\iTop\Extension\AIBase\Exception\AINetworkException;
use Itomig\iTop\Extension\AIBase\Exception\AIRateLimitException;
use Itomig\iTop\Extension\AIBase\Service\SpeechToTextService;
use LLPhant\Audio\OpenAIAudio;
use LLPhant\Audio\Transcription;
use OpenAI\Exceptions\ErrorException;
use OpenAI\Exceptions\RateLimitException;

class SpeechToTextServiceTest extends ItopDataTestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('/env-production/itomig-ai-base/vendor/autoload.php');
	}

	public function testTranscribeAudioFileReturnsTranscriptionResult(): void
	{
		$sAudioFile = tempnam(sys_get_temp_dir(), 'stttest_');
		file_put_contents($sAudioFile, 'fake-audio');

		$oTranscriber = $this->createMock(OpenAIAudio::class);
		$oTranscriber->expects(static::once())
			->method('transcribe')
			->with($sAudioFile)
			->willReturn(new Transcription('Hello world', 'english', 1.5));

		$oService = new SpeechToTextService($this->CreateEngineMock($oTranscriber));

		$oResult = $oService->TranscribeAudioFile($sAudioFile);

		static::assertSame('Hello world', $oResult->text);
		static::assertSame('english', $oResult->language);
		static::assertSame(1.5, $oResult->durationInSeconds);

		@unlink($sAudioFile);
	}

	public function testTranscribeAudioFileRejectsMissingFile(): void
	{
		$oTranscriber = $this->createMock(OpenAIAudio::class);

		$oService = new SpeechToTextService($this->CreateEngineMock($oTranscriber));

		$this->expectException(\InvalidArgumentException::class);
		$oService->TranscribeAudioFile('/nonexistent/recording.webm');
	}

	public function testTranscribeAudioContentTranscribesBinaryAndCleansUpTempFile(): void
	{
		$sBinaryContent = 'fake-binary-audio-data';
		$sCapturedPath = null;

		$oTranscriber = $this->createMock(OpenAIAudio::class);
		$oTranscriber->expects(static::once())
			->method('transcribe')
			->willReturnCallback(function (string $sPath) use (&$sCapturedPath, $sBinaryContent) {
				$sCapturedPath = $sPath;
				static::assertFileExists($sPath);
				static::assertSame($sBinaryContent, file_get_contents($sPath));
				static::assertStringEndsWith('.webm', $sPath);

				return new Transcription('transcribed text', 'german', 2.0);
			});

		$oService = new SpeechToTextService($this->CreateEngineMock($oTranscriber));

		$oResult = $oService->TranscribeAudioContent($sBinaryContent, 'webm');

		static::assertSame('transcribed text', $oResult->text);
		static::assertNotNull($sCapturedPath);
		static::assertFileDoesNotExist($sCapturedPath);
	}

	public function testTranscribeAudioContentCleansUpTempFileOnError(): void
	{
		$sCapturedPath = null;

		$oTranscriber = $this->createMock(OpenAIAudio::class);
		$oTranscriber->expects(static::once())
			->method('transcribe')
			->willReturnCallback(function (string $sPath) use (&$sCapturedPath) {
				$sCapturedPath = $sPath;

				throw new ErrorException('server exploded', new Response(500));
			});

		$oService = new SpeechToTextService($this->CreateEngineMock($oTranscriber));

		try {
			$oService->TranscribeAudioContent('fake-audio', 'mp3');
			static::fail('Expected an AINetworkException.');
		} catch (AINetworkException $e) {
			static::assertSame('server exploded', $e->getMessage());
			static::assertSame(500, $e->getCode());
		}

		static::assertNotNull($sCapturedPath);
		static::assertFileDoesNotExist($sCapturedPath);
	}

	public function testTranscribeAudioContentBase64DecodesInput(): void
	{
		$sCapturedPath = null;

		$oTranscriber = $this->createMock(OpenAIAudio::class);
		$oTranscriber->expects(static::once())
			->method('transcribe')
			->willReturnCallback(function (string $sPath) use (&$sCapturedPath) {
				$sCapturedPath = $sPath;
				static::assertStringEndsWith('.ogg', $sPath);
				static::assertSame('decoded-audio', file_get_contents($sPath));

				return new Transcription('base64 transcript');
			});

		$oService = new SpeechToTextService($this->CreateEngineMock($oTranscriber));

		$oResult = $oService->TranscribeAudioContentBase64(base64_encode('decoded-audio'), 'ogg');

		static::assertSame('base64 transcript', $oResult->text);
		static::assertFileDoesNotExist($sCapturedPath);
	}

	public function testTranscribeAudioContentBase64RejectsInvalidBase64(): void
	{
		$oTranscriber = $this->createMock(OpenAIAudio::class);
		$oService = new SpeechToTextService($this->CreateEngineMock($oTranscriber));

		$this->expectException(\InvalidArgumentException::class);
		$oService->TranscribeAudioContentBase64('%%%not-base64%%%', 'webm');
	}

	public function testTranscribeAudioContentRejectsInvalidFileExtension(): void
	{
		$oTranscriber = $this->createMock(OpenAIAudio::class);
		$oService = new SpeechToTextService($this->CreateEngineMock($oTranscriber));

		$this->expectException(\InvalidArgumentException::class);
		$oService->TranscribeAudioContent('fake-audio', 'not a valid extension');
	}

	public function testRateLimitErrorsAreMapped(): void
	{
		$oTranscriber = $this->createMock(OpenAIAudio::class);
		$oTranscriber->expects(static::once())
			->method('transcribe')
			->willThrowException(new RateLimitException(new Response(429)));

		$oService = new SpeechToTextService($this->CreateEngineMock($oTranscriber));

		$this->expectException(AIRateLimitException::class);
		$oService->TranscribeAudioFile($this->CreateAudioFile());
	}

	public function testAuthErrorsAreMapped(): void
	{
		$oTranscriber = $this->createMock(OpenAIAudio::class);
		$oTranscriber->expects(static::once())
			->method('transcribe')
			->willThrowException(new ErrorException(['message' => 'Unauthorized'], new Response(401)));

		$oService = new SpeechToTextService($this->CreateEngineMock($oTranscriber));

		$this->expectException(AIAuthException::class);
		$oService->TranscribeAudioFile($this->CreateAudioFile());
	}

	public function testUnexpectedErrorsAreMappedToNetworkException(): void
	{
		$oTranscriber = $this->createMock(OpenAIAudio::class);
		$oTranscriber->expects(static::once())
			->method('transcribe')
			->willThrowException(new \RuntimeException('unexpected'));

		$oService = new SpeechToTextService($this->CreateEngineMock($oTranscriber));

		$this->expectException(AINetworkException::class);
		$oService->TranscribeAudioFile($this->CreateAudioFile());
	}

	private function CreateEngineMock(OpenAIAudio $oTranscriber): iSpeechToTextEngineInterface
	{
		$oEngine = $this->createMock(iSpeechToTextEngineInterface::class);
		$oEngine->method('GetAudioTranscriber')
			->willReturn($oTranscriber);

		return $oEngine;
	}

	private function CreateAudioFile(): string
	{
		$sAudioFile = tempnam(sys_get_temp_dir(), 'stttest_');
		file_put_contents($sAudioFile, 'fake-audio');

		return $sAudioFile;
	}
}
