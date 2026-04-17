import java.time.Duration;
import org.openqa.selenium.WebDriver;
import org.openqa.selenium.WebElement;
import org.openqa.selenium.By;
import org.openqa.selenium.Keys;
import org.openqa.selenium.WindowType;
import org.openqa.selenium.chrome.ChromeDriver;
import org.openqa.selenium.chrome.ChromeOptions;
import org.openqa.selenium.support.ui.ExpectedConditions;
import org.openqa.selenium.support.ui.WebDriverWait;
import org.testng.Assert;
import org.testng.annotations.AfterMethod;
import org.testng.annotations.BeforeMethod;
import org.testng.annotations.Test;
import com.automation.remarks.video.annotations.Video;

public class WebsiteSectionsTest {
    WebDriver driver;
    WebDriverWait wait;
    String baseUrl = "https://redirect-720512526894.europe-west1.run.app/";
    String ShortId = "BFGfUYIfZ";

    public String getRandomURL(){
        String current = driver.getWindowHandle();
        driver.switchTo().newWindow(WindowType.TAB);
        driver.get("https://en.wikipedia.org/wiki/Special:Random");
        String urlInput = driver.getCurrentUrl();
        driver.switchTo().window(current);
        return urlInput;
    }

    @BeforeMethod
    public void setUp() {
        ChromeOptions options = new ChromeOptions();
        //options.addArguments("--headless=new");
        options.addArguments("--window-size=1920,1080");
        driver = new ChromeDriver(options);
        wait = new WebDriverWait(driver, Duration.ofSeconds(10));
        driver.get(baseUrl);
    }

    @Test
    public void testCreateShortUrl() {
        driver.findElement(By.id("urlInput")).sendKeys(getRandomURL());
        driver.findElement(By.id("submitBtn")).click();
        String shortURL = wait.until(ExpectedConditions.visibilityOfElementLocated(By.id("resRedirUrl"))).getAttribute("value");
        ShortId = shortURL.substring(shortURL.length()-9);
        Assert.assertEquals(shortURL,baseUrl+ShortId, "Unable to create Short URL");
    }

    @Test
    public void testEmptyInput() {
        driver.findElement(By.id("submitBtn")).click();
        boolean alert;
        try {
            driver.switchTo().alert();
            alert = true;
        } catch (Exception e) {
            alert = false;
        }
        Assert.assertTrue(alert, "Error is not displayed");
    }

    @Test
    public void testInvalidUrl() {
        driver.findElement(By.id("urlInput")).sendKeys("invalid-url");
        driver.findElement(By.id("submitBtn")).click();
        boolean alert;
        try {
            driver.switchTo().alert();
            alert = true;
        } catch (Exception e) {
            alert = false;
        }
        Assert.assertTrue(alert, "Error is not displayed");
    }

    @Test
    public void testCopyButton() throws Exception {
        driver.findElement(By.id("urlInput")).sendKeys(getRandomURL());
        driver.findElement(By.id("submitBtn")).click();
        Thread.sleep(2000);
        driver.findElement(By.xpath("//button[.='Copy']")).click();
        String shortURL = wait.until(ExpectedConditions.visibilityOfElementLocated(By.id("resRedirUrl"))).getAttribute("value");
        Thread.sleep(2000);
        WebElement searchInput = driver.findElement(By.id("urlInput"));
        searchInput.clear();
        searchInput.sendKeys(Keys.chord(Keys.CONTROL, "v"));
        String pastedText = searchInput.getAttribute("value");
        Assert.assertEquals(pastedText, shortURL,"Copy to Clipboard Failed");
    }

    @Test
    public void testSwitchToAnalytics() throws Exception{
        driver.findElement(By.id("tab2")).click();
        Thread.sleep(2000);
        String Heading = driver.findElement(By.xpath("(//h2)[2]")).getText();
        Assert.assertEquals(Heading,"Link Analytics","Analytics not displayed");
    }

    @Test @Video
    public void testRedirect() throws Exception {
        String url = getRandomURL();
        driver.findElement(By.id("urlInput")).sendKeys(url);
        driver.findElement(By.id("submitBtn")).click();
        Thread.sleep(2000);
        String shortUrl = driver.findElement(By.id("resRedirUrl")).getAttribute("value");
        ShortId=shortUrl.substring(shortUrl.length()-9);
        driver.get(shortUrl);
        Thread.sleep(2000);
        Assert.assertEquals(url, driver.getCurrentUrl());
    }

    @Test
    public void testFetchStats() {
        driver.findElement(By.id("tab2")).click();
        driver.findElement(By.id("searchInput")).sendKeys(ShortId);
        driver.findElement(By.id("searchBtn")).click();
        WebElement result = wait.until(ExpectedConditions.visibilityOfElementLocated(By.id("resultPanel")));
        Assert.assertTrue(result.isDisplayed(), "result panel should be visible after search");
        WebElement totalClicksLabel = driver.findElement(By.xpath("//div[@class='label' and text()='Total Clicks']"));
        WebElement totalClicksValue = driver.findElement(By.xpath("//div[text()='Total Clicks']/following-sibling::div[@class='value']"));
        Assert.assertTrue(totalClicksLabel.isDisplayed(), "Total Clicks label should be visible");
        Assert.assertFalse(totalClicksValue.getText().isEmpty(), "Total Clicks value should not be empty");
        WebElement activityTable = driver.findElement(By.className("history-table"));
        Assert.assertTrue(activityTable.isDisplayed(), "Recent Activity table should be visible");
        int rowCount = driver.findElements(By.xpath("//table[@class='history-table']/tbody/tr")).size();
        Assert.assertTrue(rowCount > 0, "Activity table should contain at least one record");
    }

    @Test
    public void testInvalidStats() throws Exception{
        driver.findElement(By.id("tab2")).click();
        driver.findElement(By.id("searchInput")).sendKeys("invalid");
        driver.findElement(By.id("searchBtn")).click();
        Thread.sleep(2000);
        String error = driver.findElement(By.xpath("//div[@id='resultPanel']/div")).getText();
        Assert.assertEquals(error,"Error: Link not found","Error is not Displayed");
    }

    @AfterMethod
    public void tearDown() {
        if (driver != null) {
            driver.quit();
        }
    }
}